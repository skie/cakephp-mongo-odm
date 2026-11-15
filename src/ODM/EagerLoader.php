<?php
declare(strict_types=1);

namespace Crustum\Mongo\ODM;

use AssertionError;
use Cake\Database\Exception\DatabaseException;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\QueryInterface;
use Crustum\Mongo\Database\Query\QueryCompiler;
use Crustum\Mongo\ODM\Association\BelongsToMany;
use Crustum\Mongo\ODM\Association\HasMany;
use Crustum\Mongo\ODM\Query\SelectQuery;
use InvalidArgumentException;

/**
 * Stores and normalizes associations to be eagerly loaded.
 *
 * MongoDB associations use embedded, external select, and aggregation lookup
 * strategies.
 *
 * @inspired-by \Cake\ORM\EagerLoader
 */
class EagerLoader
{
    /**
     * Source query currently attaching associations (hydration/casting inheritance).
     */
    private ?SelectQuery $attachQuery = null;

    /**
     * User-provided containment configuration.
     *
     * @var array<int|string, mixed>
     */
    private array $containments = [];

    /**
     * Cached normalized containment tree.
     *
     * @var array<string, \Crustum\Mongo\ODM\EagerLoadable>|null
     */
    private ?array $normalized = null;

    /**
     * Matching loader (stored separately from containments, as in cake60).
     *
     * `matching()` / `notMatching()` filter the result rows through the lookup
     * pipeline and land in `_matchingData`; they are a distinct concern from
     * containment and survive `clearContain()`.
     *
     * @var \Crustum\Mongo\ODM\EagerLoader|null
     */
    private ?EagerLoader $matching = null;

    /**
     * Associations that require external queries.
     *
     * @var list<\Crustum\Mongo\ODM\EagerLoadable>
     */
    private array $external = [];

    /**
     * Whether in-pipeline stages have been attached to the source query.
     *
     * Set by {@see attachAssociations()} so repeated attaches (e.g. a `count()`
     * on an already-executed query) never re-append `$lookup` / `$unwind`
     * stages.
     *
     * @var bool
     */
    private bool $pipelineAttached = false;

    /**
     * Aggregation stages added to the query by this loader.
     *
     * @var list<array<string, mixed>>
     */
    private array $attachedPipeline = [];

    /**
     * Alias paths whose in-pipeline lookup stages were already attached.
     *
     * @var array<string, true>
     */
    private array $attachedLookupPaths = [];

    /**
     * Alias paths already queued for external loading.
     *
     * @var array<string, true>
     */
    private array $dispatchedExternalPaths = [];

    /**
     * Alias paths of non-matching containments (nested included).
     *
     * A matching lookup on one of these paths must use a distinct
     * `$lookup.as` (`__matching_<property>`) so it never overwrites the
     * contained property or fights over the row key in hydration.
     *
     * @var array<string, true>
     */
    private array $containAliasPaths = [];

    /**
     * Options accepted by association containment configuration.
     *
     * @var array<string, true>
     */
    private array $containOptions = [
        'strategy' => true,
        'fields' => true,
        'conditions' => true,
        'sort' => true,
        'matching' => true,
        'negateMatch' => true,
        'joinType' => true,
        'queryBuilder' => true,
        'foreignKey' => true,
        'limit' => true,
        'skip' => true,
        'finder' => true,
    ];

    /**
     * Sets the associations to eagerly load.
     *
     * @param array<int|string, mixed>|string $associations Association aliases and options.
     * @param callable|null $queryBuilder Optional target query callback.
     * @return array<int|string, mixed>
     */
    public function contain(array|string $associations, ?callable $queryBuilder = null): array
    {
        if ($queryBuilder !== null) {
            if (!is_string($associations)) {
                throw new InvalidArgumentException('queryBuilder requires a string association.');
            }

            $associations = [$associations => ['queryBuilder' => $queryBuilder]];
        }

        $this->containments = $this->reformat((array)$associations, $this->containments);
        $this->normalized = null;
        $this->external = [];

        return $this->containments;
    }

    /**
     * Gets the configured containments.
     *
     * @return array<int|string, mixed>
     */
    public function getContain(): array
    {
        return $this->containments;
    }

    /**
     * Adds a new association to the list that will be used to filter the results
     * of any given query based on the results of finding records for that
     * association. A dot separated path of associations can be passed, which
     * translates to setting all those associations with the `matching` option.
     *
     * ### Options
     *
     * - `negateMatch`: Whether to add conditions negating a match on the target association.
     * - `fields`: Fields to contain.
     *
     * @param string $associationPath Dot separated association path, e.g. `Name1.Name2.Name3`.
     * @param callable|null $builder Callback used to set extra options on the filtering query.
     * @param array<string, mixed> $options Extra options for the association matching.
     * @return $this
     */
    public function setMatching(string $associationPath, ?callable $builder = null, array $options = []): static
    {
        $this->matching ??= new static();
        // `$options` first so an explicit `negateMatch`/`joinType`/`fields`
        // from `notMatching()`/`joinWith()` wins over the defaults.
        $sharedOptions = $options + ['negateMatch' => false, 'matching' => true];
        // The builder belongs to the last association in the path. Inheriting
        // it would apply the target's conditions to every association
        // leading up to it as well.
        unset($sharedOptions['queryBuilder']);

        $contains = [];
        $nested = &$contains;
        foreach (explode('.', $associationPath) as $association) {
            $nested[$association] = $sharedOptions;
            $nested = &$nested[$association];
        }

        $nested = ['matching' => true, 'queryBuilder' => $builder ?? fn($q) => $q] + $options;
        $this->matching->contain($contains);

        return $this;
    }

    /**
     * Returns the current tree of associations to be matched.
     *
     * @return array<int|string, mixed>
     */
    public function getMatching(): array
    {
        return $this->matching instanceof EagerLoader ? $this->matching->getContain() : [];
    }

    /**
     * Gets the normalized containment tree for a repository.
     *
     * @param \Crustum\Mongo\ODM\BaseCollection $repository The source collection.
     * @return array<string, \Crustum\Mongo\ODM\EagerLoadable>
     */
    public function normalized(BaseCollection $repository): array
    {
        if ($this->normalized !== null) {
            return $this->normalized;
        }

        $this->normalized = [];
        foreach ($this->containments as $alias => $options) {
            $alias = (string)$alias;
            $this->normalized[$alias] = $this->normalize($repository, $alias, $options, $alias, '');
        }

        return $this->normalized;
    }

    /**
     * Whether the query carries in-pipeline eager loads that affect the row set.
     *
     * `matching()` always joins through the pipeline (lookup + unwind), so a
     * `count()` must aggregate rather than `countDocuments($filter)`. Regular
     * `contain()` on `select`/`reference` strategies loads externally and does
     * not change the row count.
     *
     * @return bool
     */
    public function hasInPipelineLoads(): bool
    {
        return $this->getMatching() !== [];
    }

    /**
     * Attaches in-pipeline strategies and records external strategies.
     *
     * @param \Crustum\Mongo\ODM\Query\SelectQuery $query The source query.
     * @param \Crustum\Mongo\ODM\BaseCollection $repository The source collection.
     * @return void
     */
    public function attachAssociations(SelectQuery $query, BaseCollection $repository): void
    {
        if ($this->pipelineAttached) {
            return;
        }

        $this->attachQuery = $query;
        $this->external = [];
        $this->attachedLookupPaths = [];
        $this->dispatchedExternalPaths = [];
        $this->containAliasPaths = [];
        foreach ($this->normalized($repository) as $loadable) {
            $this->collectContainAliasPaths($loadable);
        }
        $this->assertMatchingJoinAliases($repository);

        do {
            $before = $this->containments;
            $this->normalized = null;
            $this->correctContainStrategiesForMatching($repository);

            foreach ($this->normalized($repository) as $loadable) {
                $this->dispatch($loadable, $query);
            }

            if ($this->matching instanceof EagerLoader) {
                foreach ($this->matching->normalized($repository) as $loadable) {
                    $this->dispatch($loadable, $query);
                }
            }
        } while ($this->containments !== $before);

        $this->ensureKeyFieldsSelected($query, $repository);
        $this->ensureLookupPropertiesProjected($query, $repository);
        $this->pipelineAttached = true;
    }

    /**
     * Whether in-pipeline eager stages have already been attached.
     *
     * @return bool
     */
    public function isPipelineAttached(): bool
    {
        return $this->pipelineAttached;
    }

    /**
     * Returns the aggregation stages this loader attached to a query.
     *
     * @return list<array<string, mixed>>
     */
    public function getAttachedPipeline(): array
    {
        return $this->attachedPipeline;
    }

    /**
     * Clears the tracked attached stages.
     *
     * @return void
     */
    public function clearAttachedPipeline(): void
    {
        $this->attachedPipeline = [];
        $this->pipelineAttached = false;
    }

    /**
     * Ensures belongsTo foreign keys are present in the projection.
     *
     * A `belongsTo` association reads its key from the source row, so an
     * explicit `select()` that omits the foreign key would break eager
     * loading. Mirroring cake's auto-fields behaviour, the foreign key is
     * appended for `belongsTo` associations. HasMany/HasOne read their key
     * from the source primary key (`_id`), which cake requires to be selected
     * explicitly, so omitting it is a real "Unable to load" error.
     *
     * @param \Crustum\Mongo\ODM\Query\SelectQuery $query The source query.
     * @param \Crustum\Mongo\ODM\BaseCollection $repository The source collection.
     * @return void
     */
    protected function ensureKeyFieldsSelected(SelectQuery $query, BaseCollection $repository): void
    {
        $projection = $query->clause('select');
        if ($projection === []) {
            return;
        }

        $needsId = false;
        foreach ($this->external as $loadable) {
            $instance = $loadable->instance();
            $type = $instance?->type();
            if (
                ($type === Association::ONE_TO_MANY || $type === Association::MANY_TO_MANY)
                && $instance->getStrategy() !== Association::STRATEGY_SELECT
            ) {
                $needsId = true;
                break;
            }
        }

        if (!$needsId) {
            foreach ($this->normalized($repository) as $loadable) {
                if (!empty($loadable->getConfig()['matching'])) {
                    continue;
                }

                $instance = $loadable->instance();
                if ($instance === null) {
                    continue;
                }

                if (!$instance->usesLookup($loadable->getConfig())) {
                    continue;
                }

                if (in_array($instance->type(), [Association::ONE_TO_ONE, Association::ONE_TO_MANY], true)) {
                    $needsId = true;
                    break;
                }
            }
        }

        if ($needsId && (int)($projection['_id'] ?? 1) === 0) {
            $query->select(['_id' => 1]);
        }

        if ($this->external === []) {
            return;
        }

        $alias = $repository->getAlias();
        foreach ($this->external as $loadable) {
            $instance = $loadable->instance();
            if ($instance === null) {
                continue;
            }

            if ($instance->type() !== Association::MANY_TO_ONE) {
                continue;
            }

            $key = $instance->getForeignKey();
            if (is_array($key)) {
                $key = $key[0] ?? null;
            }

            if ($key === null) {
                continue;
            }

            if ($key === false) {
                continue;
            }

            if (array_key_exists($key, $projection)) {
                continue;
            }

            $query->select([$alias . '.' . $key]);
            $query->markAutoSelected($key);
        }
    }

    /**
     * Keeps in-pipeline lookup properties in a limited projection.
     *
     * Aggregation compiles `$project` after `$lookup`/`$unwind`, so an explicit
     * `select()` that omits contained properties would strip them from the raw
     * row before hydration, mirroring cake JOIN fields surviving a select list.
     *
     * @param \Crustum\Mongo\ODM\Query\SelectQuery $query The source query.
     * @param \Crustum\Mongo\ODM\BaseCollection $repository The source collection.
     * @return void
     */
    protected function ensureLookupPropertiesProjected(SelectQuery $query, BaseCollection $repository): void
    {
        $projection = $query->clause('select');
        if ($projection === []) {
            return;
        }

        foreach ($this->normalized($repository) as $loadable) {
            if (!empty($loadable->getConfig()['matching'])) {
                continue;
            }

            $instance = $loadable->instance();
            if ($instance === null) {
                continue;
            }

            if (!$instance->usesLookup($loadable->getConfig())) {
                continue;
            }

            $property = $instance->getProperty();
            if (array_key_exists($property, $projection)) {
                continue;
            }

            $query->select([$property => 1]);
        }
    }

    /**
     * Gets associations that require external queries.
     *
     * @return list<\Crustum\Mongo\ODM\EagerLoadable>
     */
    public function getExternalAssociations(): array
    {
        return $this->external;
    }

    /**
     * Loads external (referenced) association results and merges them into the
     * result documents.
     *
     * Each external association runs one batched query through its loader and
     * injects the fetched rows into the matching source documents under the
     * association property. Embedded and lookup associations are handled
     * during pipeline construction and produce no external load.
     *
     * @param \Crustum\Mongo\ODM\Query\SelectQuery $query   The executed source query.
     * @param iterable<array-key, mixed>                $results The hydrated result documents.
     * @return iterable<array-key, mixed>
     */
    public function loadExternal(SelectQuery $query, iterable $results): iterable
    {
        if (!$results) {
            return $results;
        }

        $external = $this->getExternalAssociations();
        if ($external === []) {
            return $results;
        }

        if (!is_array($results)) {
            $results = iterator_to_array($results);
        }

        if ($results === []) {
            return $results;
        }

        foreach ($external as $loadable) {
            $instance = $loadable->instance();
            if ($instance === null) {
                continue;
            }

            $aliasPath = $loadable->aliasPath();
            if (!str_contains($aliasPath, '.') && $instance->requiresKeys($loadable->getConfig())) {
                $source = $instance->getSource();
                $isManyToOne = $instance->type() === Association::MANY_TO_ONE;
                $keyField = $isManyToOne
                    ? $instance->getForeignKey()
                    : $instance->getBindingKey();
                $keyField = is_array($keyField) ? ($keyField[0] ?? null) : $keyField;
                if ($keyField !== null && $keyField !== false && !$isManyToOne) {
                    $found = false;
                    foreach ($results as $result) {
                        if ($result instanceof Document && $result->has($keyField)) {
                            $found = true;
                            break;
                        }

                        if (is_array($result) && array_key_exists($keyField, $result)) {
                            $found = true;
                            break;
                        }
                    }

                    if (!$found) {
                        $message = "Unable to load `{$aliasPath}` association. Ensure foreign key in `{$source->getAlias()}` is selected.";
                        throw new InvalidArgumentException($message);
                    }
                }
            }

            $propertyPath = $loadable->propertyPath() ?? '';
            $sourcePath = str_contains($propertyPath, '.')
                ? implode('.', array_slice(explode('.', $propertyPath), 0, -1))
                : '';

            $callback = $instance->eagerLoader($loadable->getConfig() + [
                'query' => $query,
                'contain' => $loadable->associations(),
                'sourcePath' => $sourcePath,
            ]);
            $results = $callback($results);
        }

        $repository = $query->getRepository();
        if ($repository instanceof BaseCollection && $this->getMatching() === []) {
            foreach ($results as $key => $result) {
                if ($result instanceof Document) {
                    $this->reorderContainedProperties($result, $repository);
                    $results[$key] = $result;
                }
            }
        }

        return $results;
    }

    /**
     * Reorders top-level contained properties to match `contain()` order.
     *
     * In-pipeline `$lookup` associations are patched during `ResultSet` hydration;
     * external loaders attach later via `set()`, which would otherwise leave
     * lookup properties before select/subquery properties regardless of contain
     * order.
     *
     * @param \Cake\Datasource\EntityInterface $entity The hydrated root document.
     * @param \Crustum\Mongo\ODM\BaseCollection $repository The source collection.
     * @return void
     */
    private function reorderContainedProperties(EntityInterface $entity, BaseCollection $repository): void
    {
        if (!$entity instanceof Document) {
            return;
        }

        $propertyOrder = $this->topLevelContainedProperties($repository);
        if ($propertyOrder === []) {
            return;
        }

        $propertySet = array_flip($propertyOrder);
        $rootKeys = [];
        foreach (array_keys($entity->toArray()) as $key) {
            if ($key === '_matchingData') {
                continue;
            }

            if (isset($propertySet[$key])) {
                continue;
            }

            $rootKeys[] = $key;
        }

        $orderedKeys = array_merge($rootKeys, $propertyOrder);
        if ($entity->has('_matchingData')) {
            $orderedKeys[] = '_matchingData';
        }

        $entity->reorderFields($orderedKeys);
    }

    /**
     * Top-level association property names in normalized contain order.
     *
     * @param \Crustum\Mongo\ODM\BaseCollection $repository The source collection.
     * @return list<string>
     */
    private function topLevelContainedProperties(BaseCollection $repository): array
    {
        $properties = [];
        foreach (array_keys($this->getContain()) as $alias) {
            $alias = (string)$alias;
            if (str_contains($alias, '.')) {
                continue;
            }

            $association = $repository->getAssociation($alias);
            $properties[] = $association->getProperty();
        }

        return $properties;
    }

    /**
     * Gets a flattened association map for result nesting.
     *
     * @param \Crustum\Mongo\ODM\BaseCollection $repository The source collection.
     * @return list<array<string, mixed>>
     */
    public function associationsMap(BaseCollection $repository): array
    {
        $map = [];
        $this->map($this->normalized($repository), $map);
        if ($this->matching instanceof EagerLoader) {
            $this->map($this->matching->normalized($repository), $map);
        }

        return array_values($map);
    }

    /**
     * Returns the normalized attachable associations (contain + matching).
     *
     * ODM analog of cake60 `EagerLoader::attachableAssociations()`: the
     * normalized tree of associations the query can attach (in-pipeline lookup)
     * or load externally. Matching is folded into the same containment list.
     *
     * @param \Crustum\Mongo\ODM\BaseCollection $repository The collection.
     * @return array<string, \Crustum\Mongo\ODM\EagerLoadable>
     */
    public function attachableAssociations(BaseCollection $repository): array
    {
        $assocs = $this->normalized($repository);
        if ($this->matching instanceof EagerLoader) {
            foreach ($this->matching->normalized($repository) as $alias => $loadable) {
                $assocs[$alias] = $loadable;
            }
        }

        return $assocs;
    }

    /**
     * Clears all configured containment state but keeps matching joins.
     *
     * @return void
     */
    public function clearContain(): void
    {
        $this->containments = [];
        $this->normalized = null;
        $this->external = [];
        $this->containAliasPaths = [];
    }

    /**
     * Resets derived caches when the loader is cloned.
     *
     * The containment configuration is immutable config and is safe to copy by
     * value; the normalized tree and external list are re-derived lazily so a
     * cloned query never shares mutable normalization state.
     */
    public function __clone()
    {
        $this->normalized = null;
        $this->external = [];
        $this->containAliasPaths = [];
        $this->matching = $this->matching instanceof EagerLoader ? clone $this->matching : null;
    }

    /**
     * Merges containment configuration into the existing tree.
     *
     * @param array<int|string, mixed> $contain The new containments.
     * @param array<int|string, mixed> $original The existing containments.
     * @return array<int|string, mixed>
     */
    private function reformat(array $contain, array $original): array
    {
        $result = $original;
        foreach ($contain as $key => $value) {
            if (is_int($key)) {
                $key = (string)$value;
                $value = [];
            }

            if ($value instanceof EagerLoadable) {
                $asContain = $value->asContainArray();
                $key = (string)key($asContain);
                $value = current($asContain);
            }

            $path = explode('.', $key);
            $leaf = array_pop($path);
            $pointer =& $result;
            foreach ($path as $part) {
                $pointer[$part] ??= [];
                $pointer =& $pointer[$part];
            }

            if (is_array($value) && isset($value['config'], $value['associations'])) {
                $nested = $this->reformat($value['associations'], []);
                $value = $value['config'] + $nested;
            }

            if (is_callable($value)) {
                $value = ['queryBuilder' => $value];
            } elseif (is_string($value)) {
                $value = [$value => []];
            } elseif (!is_array($value)) {
                $value = [];
            }

            $pointer[$leaf] = $this->reformatOptions($value, $pointer[$leaf] ?? []);
        }

        return $result;
    }

    /**
     * Normalizes a containment options array against the accepted options.
     *
     * @param array<int|string, mixed> $options The options to normalize.
     * @param array<int|string, mixed> $existing The existing normalized options.
     * @return array<string, mixed>
     */
    private function reformatOptions(array $options, array $existing): array
    {
        $result = [];
        foreach ($existing as $key => $value) {
            $result[(string)$key] = $value;
        }

        foreach ($options as $key => $value) {
            if (is_int($key)) {
                $result[(string)$value] = [];
            } elseif ($key === 'queryBuilder' && is_callable($value) && isset($result['queryBuilder']) && is_callable($result['queryBuilder'])) {
                $first = $result['queryBuilder'];
                $second = $value;
                $result['queryBuilder'] = static fn($query) => $second($first($query));
            } elseif (isset($this->containOptions[$key]) || $key === 'association') {
                $result[$key] = $value;
            } elseif ($key === 'associations' || $key === 'config') {
                continue;
            } elseif (is_array($value)) {
                $result[$key] = $this->reformatOptions($value, $result[$key] ?? []);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * Normalizes one containment node and its nested associations.
     *
     * @param array<string, mixed> $options The containment options.
     * @param \Crustum\Mongo\ODM\BaseCollection $repository The parent repository.
     * @param string $alias The association alias.
     * @param string $aliasPath The dotted alias path.
     * @param string $propertyPath The dotted property path.
     * @param array<string, mixed>|null $parentConfig Parent loadable config for mode inheritance.
     * @return \Crustum\Mongo\ODM\EagerLoadable
     */
    private function normalize(
        BaseCollection $repository,
        string $alias,
        array $options,
        string $aliasPath,
        string $propertyPath,
        ?array $parentConfig = null,
    ): EagerLoadable {
        $association = $options['association'] ?? null;
        if (!$association instanceof Association) {
            $association = $repository->getAssociation($alias);
        }

        unset($options['association']);

        if (($options['matching'] ?? false) === true) {
            $propertyPath = '_matchingData.' . $alias;
        } else {
            $propertyPath = trim($propertyPath . '.' . $association->getProperty(), '.');
        }

        $target = $association->getTarget();
        $config = array_intersect_key($options, $this->containOptions);
        $config += ['strategy' => $this->defaultStrategy($association)];
        if (isset($config['finder']) && is_array($config['finder'])) {
            $finderName = array_key_first($config['finder']);
            $finderOptions = $config['finder'][$finderName] ?? [];
            $config['finder'] = fn(): QueryInterface => $association->find((string)$finderName, ...(array)$finderOptions);
        } elseif (isset($config['finder']) && is_string($config['finder'])) {
            $finderName = $config['finder'];
            $config['finder'] = fn(): QueryInterface => $association->find($finderName);
        }

        $config = $this->applyQueryBuilder($config, $target, $parentConfig);
        $nestedMatching = $config['_matching'] ?? [];
        unset($config['_matching']);
        $loadable = new EagerLoadable(
            $alias,
            $association,
            $config,
            $aliasPath,
            $propertyPath,
            $association->canBeJoined($config),
            $config['matching'] ?? null,
            $alias,
        );

        foreach ($options as $nestedAlias => $nestedOptions) {
            if (isset($this->containOptions[$nestedAlias])) {
                continue;
            }

            if ($nestedAlias === 'association') {
                continue;
            }

            if ($nestedAlias === 'associations') {
                continue;
            }

            if ($nestedAlias === 'config') {
                continue;
            }

            if (!is_array($nestedOptions)) {
                continue;
            }

            $loadable->addAssociation(
                $nestedAlias,
                $this->normalize($target, $nestedAlias, $nestedOptions, $aliasPath . '.' . $nestedAlias, $propertyPath, $config),
            );
        }

        foreach ($nestedMatching as $nestedAlias => $nestedOptions) {
            $nestedOptions = is_array($nestedOptions) ? $nestedOptions : [];
            $nestedOptions['matching'] = true;
            // A nested `matching()` may share its name with a contained
            // association (`contain(['Articles' => fn($q) => $q->matching('Tags'),
            // 'Articles.Tags'])`). Both nodes must survive: the contain loads
            // the property, the matching filters it. Keys are iteration-only
            // (downstream code keys off aliasPath), so the matching node gets
            // a distinct internal key instead of overwriting the contain node.
            $key = $nestedAlias;
            if (array_key_exists($key, $loadable->associations())) {
                $key .= '#matching';
            }

            $loadable->addAssociation(
                $key,
                $this->normalize($target, $nestedAlias, $nestedOptions, $aliasPath . '.' . $nestedAlias, $propertyPath, $config),
            );
        }

        $this->assignMatchingSelectFields($loadable);

        return $loadable;
    }

    /**
     * Gets the default strategy for an association.
     *
     * @param \Crustum\Mongo\ODM\Association $association The association.
     * @return string
     */
    private function defaultStrategy(Association $association): string
    {
        $strategy = $association->getStrategy();
        if ($strategy === Association::STRATEGY_EMBED || $strategy === Association::STRATEGY_LOOKUP) {
            return $strategy;
        }

        return Association::STRATEGY_SELECT;
    }

    /**
     * Applies a containment query builder to the association config.
     *
     * @param array<string, mixed> $config The association config.
     * @param \Crustum\Mongo\ODM\BaseCollection $target The target collection.
     * @param array<string, mixed>|null $parentConfig The parent association config.
     * @return array<string, mixed>
     */
    private function applyQueryBuilder(array $config, BaseCollection $target, ?array $parentConfig = null): array
    {
        if (!isset($config['queryBuilder']) || !is_callable($config['queryBuilder'])) {
            return $config;
        }

        $query = $target->query();
        $query->eagerLoaded(true);
        $this->inheritQueryModes($query, $parentConfig);
        $built = ($config['queryBuilder'])($query);
        if ($built instanceof SelectQuery) {
            $query = $built;
        }

        $config['_hydrate'] = $query->isHydrationEnabled();
        $config['_resultsCasting'] = $query->isResultsCastingEnabled();
        $config['_surrogateQuery'] = $query;

        if (!empty($config['matching']) && $query->getEagerLoader()->getContain() !== []) {
            throw new DatabaseException(sprintf(
                '`%s` association cannot contain() associations when using JOIN strategy.',
                $target->getAlias(),
            ));
        }

        $compiled = $query->compile();
        /** @var array<string, mixed> $filter */
        $filter = $compiled['filter'] ?? [];
        if ($filter === []) {
            /** @var array<string, mixed> $filter */
            $filter = $query->clause('where') ?? [];
        }

        if ($filter !== []) {
            $config['conditions'] = array_merge(
                is_array($config['conditions'] ?? null) ? $config['conditions'] : [],
                $filter,
            );
        }

        $projection = QueryCompiler::compiledProjection($compiled);
        if ($projection === []) {
            $projection = $query->clause('select') ?? [];
        }

        if ($projection !== [] && empty($config['fields'])) {
            $config['fields'] = $projection;
        }

        if ($query->isAutoFieldsEnabled()) {
            $config['autoFields'] = true;
        }

        if (($compiled['options']['sort'] ?? []) !== [] && !isset($config['sort'])) {
            $config['sort'] = $compiled['options']['sort'];
        }

        $nestedMatching = $query->getEagerLoader()->getMatching();
        if ($nestedMatching !== []) {
            $config['_matching'] = $nestedMatching;
        }

        return $config;
    }

    /**
     * Copies hydration and result-casting mode from the attaching or parent query.
     *
     * @param \Crustum\Mongo\ODM\Query\SelectQuery $query The target query.
     * @param array<string, mixed>|null $parentConfig Parent loadable config.
     * @return void
     */
    private function inheritQueryModes(SelectQuery $query, ?array $parentConfig = null): void
    {
        if ($parentConfig !== null) {
            if (array_key_exists('_hydrate', $parentConfig)) {
                $query->hydrate((bool)$parentConfig['_hydrate']);
            }

            if (array_key_exists('_resultsCasting', $parentConfig)) {
                if ($parentConfig['_resultsCasting']) {
                    $query->enableResultsCasting();
                } else {
                    $query->disableResultsCasting();
                }
            }

            return;
        }

        if (!$this->attachQuery instanceof SelectQuery) {
            return;
        }

        $query->hydrate($this->attachQuery->isHydrationEnabled());
        if ($this->attachQuery->isResultsCastingEnabled()) {
            $query->enableResultsCasting();
        } else {
            $query->disableResultsCasting();
        }
    }

    /**
     * Distinct `$lookup.as` for a matching association on a contained path.
     *
     * Mirrors the BTM `__matching_<property>` / `__matching_join_<property>`
     * convention for every association type. Junction aliases only exist for
     * `BelongsToMany`; other types only use the target part.
     *
     * @param \Crustum\Mongo\ODM\Association $association The matching association.
     * @param string $part Either `target` or `junction`.
     * @return string
     */
    private function matchingLookupAlias(Association $association, string $part): string
    {
        $property = $association->getProperty();

        return $part === 'junction'
            ? '__matching_join_' . $property
            : '__matching_' . $property;
    }

    /**
     * Forces contain of an association also used in matching / joinWith onto
     * the external select loader (cake60 `EagerLoader::resolveJoins()`).
     *
     * Matching `$lookup.as` uses the short property name. A second contain
     * lookup with the same alias would overwrite it, so contain hydrates
     * separately and optional parents still return.
     *
     * @param \Crustum\Mongo\ODM\BaseCollection $repository The source collection.
     * @return void
     */
    private function correctContainStrategiesForMatching(BaseCollection $repository): void
    {
        if (!$this->matching instanceof EagerLoader) {
            return;
        }

        $matching = $this->matching->normalized($repository);
        foreach ($this->normalized($repository) as $alias => $loadable) {
            if (!isset($matching[$alias])) {
                continue;
            }

            if (!empty($loadable->getConfig()['matching'])) {
                continue;
            }

            $config = $loadable->getConfig();
            $strategy = $config['strategy'] ?? Association::STRATEGY_LOOKUP;
            if ($strategy === Association::STRATEGY_LOOKUP || $strategy === Association::STRATEGY_JOIN) {
                $config['strategy'] = Association::STRATEGY_SELECT;
                $loadable->setConfig($config);
            }

            $loadable->setCanBeJoined(false);
        }
    }

    /**
     * Moves dotted `select()` fields from a nested matching builder onto the
     * association they belong to (cake JOIN select-list analog).
     *
     * `leftJoinWith('articles.tags', fn ($q) => $q->select(['articles.id', 'tags.name']))`
     * runs the builder on the leaf query; parent columns must not leak into the
     * tags `$project`.
     *
     * @param \Crustum\Mongo\ODM\EagerLoadable $loadable The parent matching node.
     * @return void
     */
    private function assignMatchingSelectFields(EagerLoadable $loadable): void
    {
        $association = $loadable->instance();
        $config = $loadable->getConfig();
        if (!$association instanceof Association || empty($config['matching'])) {
            return;
        }

        $parentPrefixes = $this->matchingFieldPrefixes($association);
        $parentFields = $this->matchingFieldsMap($config['fields'] ?? null);

        foreach ($loadable->associations() as $child) {
            $this->assignMatchingSelectFields($child);
            $childAssociation = $child->instance();
            $childConfig = $child->getConfig();
            $childFields = $this->matchingFieldsMap($childConfig['fields'] ?? null);
            if ($childFields === []) {
                continue;
            }

            $childPrefixes = $childAssociation instanceof Association
                ? $this->matchingFieldPrefixes($childAssociation)
                : [];
            $kept = [];
            foreach ($childFields as $field => $value) {
                $field = (string)$field;
                $parentBare = $this->matchingFieldBareName($field, $parentPrefixes);
                if ($parentBare !== null) {
                    $parentFields[$parentBare] = $value;
                    continue;
                }

                $childBare = $this->matchingFieldBareName($field, $childPrefixes) ?? $field;
                $kept[$this->matchingPrimaryKeyAlias($childBare)] = $value;
            }

            $childConfig['fields'] = $kept;
            $child->setConfig($childConfig);
        }

        if ($parentFields !== []) {
            $config['fields'] = $parentFields;
            $loadable->setConfig($config);
        }
    }

    /**
     * Alias / property prefixes that own matching select fields.
     *
     * @param \Crustum\Mongo\ODM\Association $association The association.
     * @return list<string>
     */
    private function matchingFieldPrefixes(Association $association): array
    {
        return array_values(array_unique(array_filter(
            [
                $association->getAlias(),
                $association->getName(),
                $association->getProperty(),
            ],
            static fn(string $prefix): bool => $prefix !== '',
        )));
    }

    /**
     * Normalizes a matching fields option to a field => value map.
     *
     * @param mixed $fields The fields option (`false` means filter-only).
     * @return array<string, mixed>
     */
    private function matchingFieldsMap(mixed $fields): array
    {
        if (!is_array($fields) || $fields === []) {
            return [];
        }

        if (array_is_list($fields)) {
            return array_fill_keys(array_map(strval(...), $fields), 1);
        }

        $mapped = [];
        foreach ($fields as $field => $value) {
            $mapped[(string)$field] = $value === true ? 1 : $value;
        }

        return $mapped;
    }

    /**
     * Strips an association prefix from a matching select field.
     *
     * @param string $field The raw field name.
     * @param list<string> $prefixes Association aliases that own the field.
     * @return string|null The bare field, or null when the field is not prefixed.
     */
    private function matchingFieldBareName(string $field, array $prefixes): ?string
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($field, $prefix . '.')) {
                return $this->matchingPrimaryKeyAlias(substr($field, strlen($prefix) + 1));
            }
        }

        return null;
    }

    /**
     * Maps cake `id` onto Mongo `_id` in matching projections.
     *
     * @param string $field The bare field name.
     * @return string
     */
    private function matchingPrimaryKeyAlias(string $field): string
    {
        return $field === 'id' ? '_id' : $field;
    }

    /**
     * Throws when matching / joinWith aliases collide, matching cake60
     * `EagerLoader::mergeJoins()`.
     *
     * Matching `$lookup.as` uses the association property name. Two joins that
     * share the short alias (`Authors` vs `Articles.Authors`) would overwrite
     * the same pipeline field, so the query is rejected instead.
     *
     * Contain uses prefixed lookup aliases and is not checked here.
     *
     * @param \Crustum\Mongo\ODM\BaseCollection $repository The source collection.
     * @return void
     */
    private function assertMatchingJoinAliases(BaseCollection $repository): void
    {
        if (!$this->matching instanceof EagerLoader) {
            return;
        }

        $this->resolveMatchingJoins($this->matching->normalized($repository));
    }

    /**
     * Collects matching joins keyed by short alias, merging nested joins.
     *
     * @param array<string, \Crustum\Mongo\ODM\EagerLoadable> $associations Matching loadables.
     * @return array<string, \Crustum\Mongo\ODM\EagerLoadable>
     */
    private function resolveMatchingJoins(array $associations): array
    {
        $result = [];
        foreach ($associations as $alias => $loadable) {
            $result[$alias] = $loadable;
            $result = $this->mergeMatchingJoins(
                $result,
                $this->resolveMatchingJoins($loadable->associations()),
            );
        }

        return $result;
    }

    /**
     * Merges association joins and throws when two paths share a short alias.
     *
     * @param array<string, \Crustum\Mongo\ODM\EagerLoadable> $existing Joins already collected.
     * @param array<string, \Crustum\Mongo\ODM\EagerLoadable> $incoming Nested joins to merge.
     * @return array<string, \Crustum\Mongo\ODM\EagerLoadable>
     */
    private function mergeMatchingJoins(array $existing, array $incoming): array
    {
        foreach ($incoming as $alias => $loadable) {
            if (isset($existing[$alias])) {
                throw new AssertionError(sprintf(
                    'You cannot join with `%s` because it conflicts with the existing `%s` join.'
                        . ' The existing join will be lost.',
                    $loadable->aliasPath(),
                    $existing[$alias]->aliasPath(),
                ));
            }
        }

        return $existing + $incoming;
    }

    /**
     * Dispatches one normalized node and all of its descendants.
     *
     * @param \Crustum\Mongo\ODM\EagerLoadable $loadable The node to dispatch.
     * @param \Crustum\Mongo\ODM\Query\SelectQuery $query The source query.
     * @return void
     */
    private function dispatch(EagerLoadable $loadable, SelectQuery $query, ?string $parentProperty = null): void
    {
        $association = $loadable->instance();
        if (!$association instanceof Association) {
            return;
        }

        $strategy = $loadable->getConfig()['strategy'];
        $matching = (bool)($loadable->getConfig()['matching'] ?? false);
        $aliasPath = $loadable->aliasPath();
        $parentAliasPath = str_contains($aliasPath, '.')
            ? substr($aliasPath, 0, (int)strrpos($aliasPath, '.'))
            : null;
        $parentLookupMissing = $parentAliasPath !== null
            && !isset($this->attachedLookupPaths[$parentAliasPath]);
        if ($association instanceof BelongsToMany) {
            $path = $loadable->aliasPath();
            $config = $loadable->getConfig();
            if ($parentProperty !== null && $parentLookupMissing) {
                // Nested under an externally-loaded parent: the parent rows
                // do not exist in this pipeline (matching belongs to the
                // external parent query via its own queryBuilder, contain
                // loads through it). Attaching here would scope lookups to a
                // dangling prefix.
                return;
            }

            if ($parentProperty !== null) {
                $config['lookupPrefix'] = $parentProperty;
            }

            if ($matching && $this->hasMatchingChildren($loadable)) {
                $config['deferNegateMatch'] = true;
            }

            // matching() + contain() on the same BTM alias share the short
            // `$lookup.as`. When the contain already claimed the path, matching
            // must use distinct junction/target aliases so both lookups coexist
            // in the pipeline instead of one silently overwriting the other.
            if ($matching && !isset($config['lookupAlias']) && (isset($this->attachedLookupPaths[$path]) || isset($this->containAliasPaths[$path]))) {
                $config['lookupAlias'] = $this->matchingLookupAlias($association, 'target');
                $config['lookupJoinAlias'] = $this->matchingLookupAlias($association, 'junction');
                $loadable->setConfig($config);
            }

            if (!isset($this->attachedLookupPaths[$path]) || $matching) {
                $surrogate = $config['_surrogateQuery'] ?? null;
                if (!$surrogate instanceof SelectQuery) {
                    $surrogate = $association->buildAttachSurrogateQuery($config);
                } else {
                    // Builder-produced queries never dispatched `beforeFind`;
                    // behavior hooks (Translate rowMapper, translation
                    // sub-pipeline) attach there. Idempotent when fired.
                    $surrogate->triggerBeforeFind();
                }

                $surrogatePipeline = $surrogate->clause('pipeline');
                if (is_array($surrogatePipeline) && $surrogatePipeline !== []) {
                    $config['targetPipeline'] = array_merge(
                        (array)($config['targetPipeline'] ?? []),
                        $surrogatePipeline,
                    );
                }

                $stages = $association->buildPipeline($config);
                if ($stages !== []) {
                    $query->pipeline($stages);
                    $this->attachedPipeline = array_merge($this->attachedPipeline, $stages);
                }

                $this->attachedLookupPaths[$path] = true;

                $association->formatAssociationResults($query, $surrogate, [
                    'propertyPath' => $loadable->propertyPath(),
                    'formatterQuery' => $surrogate,
                ]);
                if (!$matching) {
                    $association->bindNewAssociations($query, $surrogate, [
                        'aliasPath' => $loadable->aliasPath(),
                    ]);
                }
            }
        } elseif (
            !$matching
            && (
                $association instanceof HasMany
                || $strategy === 'select'
                || $strategy === 'reference'
                || $parentLookupMissing
                || ($strategy === Association::STRATEGY_LOOKUP && !$association->usesLookup($loadable->getConfig()))
            )
        ) {
            $path = $loadable->aliasPath();
            if (!isset($this->dispatchedExternalPaths[$path])) {
                $this->external[] = $loadable;
                $this->dispatchedExternalPaths[$path] = true;
            }
        } else {
            $path = $loadable->aliasPath();
            if (isset($this->attachedLookupPaths[$path])) {
                foreach ($loadable->associations() as $nested) {
                    $this->dispatch($nested, $query, $this->nestedLookupPrefix($loadable, $association));
                }

                return;
            }

            $config = $loadable->getConfig();
            if ($parentProperty !== null) {
                $config['lookupPrefix'] = $parentProperty;
            }

            if ($matching && !isset($config['lookupAlias']) && isset($this->containAliasPaths[$path])) {
                $config['lookupAlias'] = $this->matchingLookupAlias($association, 'target');
                $loadable->setConfig($config);
            }

            if ($matching && $this->hasMatchingChildren($loadable)) {
                $config['deferNegateMatch'] = true;
            }

            $surrogate = $association->buildAttachSurrogateQuery($config);

            if ($matching && $surrogate->getEagerLoader()->getContain() !== []) {
                throw new DatabaseException(sprintf(
                    '`%s` association cannot contain() associations when using JOIN strategy.',
                    $association->getName(),
                ));
            }

            $association->formatAssociationResults($query, $surrogate, [
                'propertyPath' => $loadable->propertyPath(),
            ]);
            $association->bindNewAssociations($query, $surrogate, [
                'aliasPath' => $loadable->aliasPath(),
            ]);

            $config = $association->mergeSurrogateIntoConfig($surrogate, $config);

            $stages = $association->buildPipeline($config);
            if ($stages !== []) {
                $query->pipeline($stages);
                $this->attachedPipeline = array_merge($this->attachedPipeline, $stages);
            }

            $this->attachedLookupPaths[$path] = true;
        }

        foreach ($loadable->associations() as $nested) {
            $this->dispatch($nested, $query, $this->nestedLookupPrefix($loadable, $association));
        }
    }

    /**
     * Prefix for a nested `$lookup.localField` (and contain nesting).
     *
     * Matching unwinds onto the document root, so the prefix is the parent
     * property name, or its distinct matching alias when a contain on the
     * same path claimed the short name. Nested contain keeps the parent
     * document, so the prefix is the full property path (`client.order`).
     *
     * @param \Crustum\Mongo\ODM\EagerLoadable $loadable The parent loadable.
     * @param \Crustum\Mongo\ODM\Association $association The parent association.
     * @return string
     */
    private function nestedLookupPrefix(EagerLoadable $loadable, Association $association): string
    {
        if (!empty($loadable->getConfig()['matching'])) {
            $alias = $loadable->getConfig()['lookupAlias'] ?? '';
            if (is_string($alias) && $alias !== '') {
                return $alias;
            }

            return $association->getProperty();
        }

        return $loadable->propertyPath() ?? $association->getProperty();
    }

    /**
     * Whether a loadable carries nested matching children.
     *
     * @param \Crustum\Mongo\ODM\EagerLoadable $loadable The loadable node.
     * @return bool
     */
    private function hasMatchingChildren(EagerLoadable $loadable): bool
    {
        return array_any($loadable->associations(), fn(EagerLoadable $child): bool => !empty($child->getConfig()['matching']));
    }

    /**
     * Records alias paths of non-matching containments (nested included).
     *
     * Matching lookups on a recorded path use a distinct `$lookup.as` so the
     * contained property keeps its shape regardless of strategy.
     *
     * @param \Crustum\Mongo\ODM\EagerLoadable $loadable The contain node.
     * @return void
     */
    private function collectContainAliasPaths(EagerLoadable $loadable): void
    {
        if (empty($loadable->getConfig()['matching'])) {
            $this->containAliasPaths[$loadable->aliasPath()] = true;
        }

        foreach ($loadable->associations() as $nested) {
            $this->collectContainAliasPaths($nested);
        }
    }

    /**
     * Flattens the normalized tree into an association map.
     *
     * @param array<string, \Crustum\Mongo\ODM\EagerLoadable> $loadables The nodes to flatten.
     * @param array<int, array<string, mixed>> $map The output map, filled by reference.
     * @return void
     */
    private function map(array $loadables, array &$map): void
    {
        foreach ($loadables as $loadable) {
            $map[] = [
                'alias' => $loadable->name(),
                'aliasPath' => $loadable->aliasPath(),
                'propertyPath' => $loadable->propertyPath(),
                'strategy' => $loadable->getConfig()['strategy'],
                'instance' => $loadable->instance(),
                'config' => $loadable->getConfig(),
                'nestKey' => $loadable->name(),
                'matching' => (bool)($loadable->getConfig()['matching'] ?? false),
            ];
            $this->map($loadable->associations(), $map);
        }
    }
}
