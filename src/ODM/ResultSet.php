<?php
declare(strict_types=1);

namespace Crustum\Mongo\ODM;

use Cake\Collection\CollectionTrait;
use Cake\Collection\Iterator\BufferedIterator;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\ResultSetInterface;
use Cake\I18n\DateTime as CakeDateTime;
use Countable;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Driver\MongoDriver;
use Crustum\Mongo\Database\ResultSet as DatabaseResultSet;
use Crustum\Mongo\Database\Type\TypeFactory;
use Crustum\Mongo\ODM\Association\BelongsToMany;
use Crustum\Mongo\ODM\Association\Embedded;
use Crustum\Mongo\ODM\Association\HasMany;
use Crustum\Mongo\ODM\Query\SelectQuery;
use IteratorIterator;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Model\BSONArray;
use MongoDB\Model\BSONDocument;
use UnexpectedValueException;

/**
 * Represents the results obtained after executing an ODM query.
 *
 * Hydration happens lazily in `current()`: each raw Mongo row is converted
 * through the repository type map, `_id` is exposed as `id` (string form so
 * debug output stays readable), and contained / matching associations are
 * deconstructed into hydrated Documents. Result formatters, MapReduce and DTO
 * projection run on the query layer, mirroring the pre-refactor `src/ODM/ResultSet.php`.
 *
 * @see elastic-search/src/ResultSet.php (simpler sibling)
 * @template TKey
 * @template TValue
 * @implements \Cake\Datasource\ResultSetInterface<TKey, TValue>
 * @extends \IteratorIterator<TKey, TValue, \Traversable<TKey, TValue>>
 */
class ResultSet extends IteratorIterator implements ResultSetInterface
{
    /** @use \Cake\Collection\CollectionTrait<TKey, TValue> */
    use CollectionTrait;

    /**
     * The query that produced these results.
     *
     * @var \Crustum\Mongo\ODM\Query\SelectQuery|null
     */
    protected ?SelectQuery $query = null;

    /**
     * Flattened association map keyed by contain path.
     *
     * @var array<string, array{instance: \Crustum\Mongo\ODM\Association, config: array<string, mixed>, nestKey: string, matching: bool, external: bool}>
     */
    protected array $_containMap = [];

    /**
     * Hydrated rows cache keyed by iteration index.
     *
     * Re-iterating / calling `toArray()` / `__debugInfo()` must return the same
     * object instances (cake60 hydrates once at execution time), so hydration
     * results are cached per position.
     *
     * @var array<int, mixed>
     */
    protected array $hydrated = [];

    /**
     * Constructor.
     *
     * Mongo cursors are single-pass iterators, so the raw rows are buffered to
     * allow rewind / repeated iteration (needed by `first()`, `toArray()`,
     * `__debugInfo`, and serialization).
     *
     * @param iterable<array-key, mixed> $items The raw cursor / rows.
     * @param \Crustum\Mongo\ODM\Query\SelectQuery|null $query The query that produced these results.
     */
    public function __construct(iterable $items, ?SelectQuery $query = null)
    {
        parent::__construct(new BufferedIterator($items));
        $this->query = $query;
        if ($query instanceof SelectQuery) {
            $this->_calculateAssociationMap($query);
        }
    }

    /**
     * Binds the originating query and rebuilds the association map.
     *
     * @param \Crustum\Mongo\ODM\Query\SelectQuery $query The query.
     * @return void
     */
    public function setQuery(SelectQuery $query): void
    {
        $this->query = $query;
        $this->_calculateAssociationMap($query);
    }

    /**
     * Returns the query that produced these results.
     *
     * @return \Crustum\Mongo\ODM\Query\SelectQuery|null
     */
    public function getQuery(): ?SelectQuery
    {
        return $this->query;
    }

    /**
     * Returns the current row, hydrated lazily and cached per position.
     *
     * Unhydrated and DTO rows are returned as arrays with `_id` exposed as
     * `id`; hydrated rows become Documents with contained / matching
     * associations deconstructed.
     *
     * @return mixed
     */
    public function current(): mixed
    {
        $index = $this->key();
        if (array_key_exists($index, $this->hydrated)) {
            return $this->hydrated[$index];
        }

        $result = $this->getInnerIterator()->current();

        if (!$this->query instanceof SelectQuery || !$this->query->isHydrationEnabled() || $this->query->isDtoProjectionEnabled()) {
            if (is_array($result) || $result instanceof BSONDocument) {
                $data = $this->convertRow((array)$result);
                $data = $this->deconstructBelongsToMany($data);
                $data = $this->applyMatchingData($data);
                $data = $this->applyContainedDefaults($data);

                return $this->hydrated[$index] = $data;
            }

            return $this->hydrated[$index] = $result;
        }

        if (is_array($result) || $result instanceof BSONDocument) {
            $data = $this->convertRow((array)$result);
            $data = $this->hydrateJoinData($data);

            return $this->hydrated[$index] = $this->groupResult($data);
        }

        return $this->hydrated[$index] = $result;
    }

    /**
     * Hydrates ad-hoc `$lookup` join results into target Documents.
     *
     * The Database-layer join facade appends `$lookup` stages whose `as`
     * aliases carry raw nested arrays. When the query knows those aliases
     * (alias → target collection), each nested item becomes a hydrated
     * Document of the target collection.
     *
     * @param array<string, mixed> $row The converted row data.
     * @return array<string, mixed>
     */
    protected function hydrateJoinData(array $row): array
    {
        $query = $this->query;
        if (!$query instanceof SelectQuery) {
            return $row;
        }

        $joins = $query->getJoinAliases();
        if ($joins === []) {
            return $row;
        }

        $connection = $query->getConnection();
        if (!$connection instanceof Connection) {
            return $row;
        }

        foreach ($joins as $alias => $collection) {
            if (!isset($row[$alias])) {
                continue;
            }

            if (!is_array($row[$alias])) {
                continue;
            }

            $target = new BaseCollection([
                'alias' => $alias,
                'collection' => $collection,
                'connection' => $connection,
            ]);
            if (array_is_list($row[$alias])) {
                $row[$alias] = array_map(
                    fn(mixed $item): EntityInterface => $this->hydrateRow((array)$item, $target),
                    $row[$alias],
                );
            } else {
                $row[$alias] = $this->hydrateRow($row[$alias], $target);
            }
        }

        return $row;
    }

    /**
     * Converts a row through the repository type map.
     *
     * @param array<string, mixed> $row The row data.
     * @return array<string, mixed>
     */
    protected function convertRow(array $row): array
    {
        $repository = $this->query?->getRepository();
        if (!$repository instanceof BaseCollection) {
            return $row;
        }

        return $this->convertRowWith($row, $repository);
    }

    /**
     * Converts a row through a specific repository type map.
     *
     * Row keys must be field names: a numeric key means a list leaked into a
     * document slot upstream (pipeline shape regression), fail loudly.
     *
     * @param array<array-key, mixed> $row The row data.
     * @param \Crustum\Mongo\ODM\BaseCollection $repository The repository whose schema drives casting.
     * @return array<string, mixed>
     * @throws \UnexpectedValueException When a row key is not a field name.
     */
    protected function convertRowWith(array $row, BaseCollection $repository): array
    {
        $schema = $repository->getSchema();
        $driver = $repository->getConnection()?->getDriver();

        foreach ($row as $field => $value) {
            if (!is_string($field)) {
                throw new UnexpectedValueException(sprintf(
                    'Cannot hydrate `%s`: row key `%s` is not a field name. ' .
                    'A list reached a document slot — the producing pipeline must keep ' .
                    'contained lists and matching documents under distinct keys.',
                    $repository->getRegistryAlias(),
                    var_export($field, true),
                ));
            }

            $typeName = $schema->getColumnType($field);
            if ($typeName === null && $this->query instanceof SelectQuery) {
                $typeName = $this->query->getTypeMap()->type($field);
            }

            if ($typeName === null) {
                if ($value instanceof BSONDocument || $value instanceof BSONArray) {
                    $row[$field] = self::bsonToArray($value);
                } elseif ($value instanceof ObjectId) {
                    $row[$field] = (string)$value;
                } elseif ($value instanceof UTCDateTime) {
                    $row[$field] = new CakeDateTime($value->toDateTime());
                }

                continue;
            }

            if (!$driver instanceof MongoDriver) {
                continue;
            }

            $row[$field] = TypeFactory::build($typeName)->toPHP($value, $driver);
        }

        return $row;
    }

    /**
     * Recursively converts BSON values into plain arrays.
     *
     * @param mixed $value The BSON value to convert.
     * @return mixed
     */
    protected static function bsonToArray(mixed $value): mixed
    {
        if ($value instanceof BSONArray) {
            return array_map([self::class, 'bsonToArray'], $value->getArrayCopy());
        }

        if ($value instanceof BSONDocument) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = self::bsonToArray($v);
            }

            return $out;
        }

        if (is_array($value)) {
            return array_map([self::class, 'bsonToArray'], $value);
        }

        if ($value instanceof ObjectId) {
            return (string)$value;
        }

        if ($value instanceof UTCDateTime) {
            return new CakeDateTime($value->toDateTime());
        }

        return $value;
    }

    /**
     * Calculates the flattened association map for a query.
     *
     * @param \Crustum\Mongo\ODM\Query\SelectQuery $query The query.
     * @return void
     */
    protected function _calculateAssociationMap(SelectQuery $query): void
    {
        $repository = $query->getRepository();
        if (!$repository instanceof BaseCollection) {
            $this->_containMap = [];

            return;
        }

        $map = [];
        foreach ($query->getEagerLoader()->associationsMap($repository) as $entry) {
            // A `matching()` + `contain()` on the same association yields two
            // loadables sharing an aliasPath; keep both so `_matchingData` and
            // the contained property can coexist (cake parity).
            $key = $entry['aliasPath'] . ($entry['matching'] ? '#matching' : '');
            $map[$key] = [
                'instance' => $entry['instance'],
                'config' => $entry['config'],
                'nestKey' => $entry['nestKey'],
                'matching' => $entry['matching'],
                'external' => false,
            ];
        }

        foreach ($query->getEagerLoader()->getExternalAssociations() as $loadable) {
            $key = $loadable->aliasPath();
            if (isset($map[$key])) {
                $map[$key]['external'] = true;
            }
        }

        $this->_containMap = $map;
    }

    /**
     * Trims a root row to the fields selected via `select()`.
     *
     * Mongo rows are already nested, so a projection filters the root document
     * fields. Include-style projections (`field => 1`) keep only the listed
     * fields; exclude-style projections (`field => 0`) drop the listed fields.
     * Nested association data is left untouched — it is deconstructed before
     * the entity is built. A missing key (e.g. `_id` not selected) surfaces as
     * absent on the row, so eager loading can detect unusable selects.
     *
     * @param array<string, mixed> $row The converted row data.
     * @return array<string, mixed>
     */
    protected function applySelectClause(array $row): array
    {
        $projection = $this->query?->clause('select') ?? [];
        if ($projection === []) {
            return $row;
        }

        $exclude = array_all(
            $projection,
            fn(mixed $v): bool => $v === 0 || $v === '0',
        );
        if ($exclude) {
            return array_diff_key($row, array_flip(array_keys($projection)));
        }

        $keep = [];
        foreach ($projection as $key => $value) {
            if (is_array($value)) {
                // `$slice` / `$elemMatch` projection specs keep their field.
                $keep[] = (string)$key;
            } elseif ((int)$value === 1) {
                $keep[] = (string)$key;
            } elseif (is_string($value) && str_starts_with($value, '$')) {
                $keep[] = (string)$key;
            } elseif (is_string($value) && !str_starts_with($value, '$')) {
                $keep[] = is_string($key) ? $key : $value;
            }
        }

        foreach ($this->_containMap as $assoc) {
            if (!empty($assoc['matching'])) {
                continue;
            }

            if (($assoc['config']['strategy'] ?? '') === Association::STRATEGY_SELECT) {
                continue;
            }

            $keep[] = $assoc['instance']->getProperty();
        }

        return array_intersect_key($row, array_fill_keys(array_unique($keep), true));
    }

    /**
     * Whether an association hydrates as a single nullable entity on the row.
     *
     * @param \Crustum\Mongo\ODM\Association $instance The association instance.
     * @return bool
     */
    protected function isNullableSingleAssociation(Association $instance): bool
    {
        if ($instance instanceof Embedded) {
            return false;
        }

        return in_array($instance->type(), [Association::ONE_TO_ONE, Association::MANY_TO_ONE], true);
    }

    /**
     * Ensures empty has-one / belongs-to slots exist as null on raw rows.
     *
     * In-pipeline `$lookup` with no match can omit the property entirely after
     * `$unwind`; cake parity expects the key present with a `null` value.
     *
     * @param array<string, mixed> $row The converted row data.
     * @return array<string, mixed>
     */
    protected function applyContainedDefaults(array $row): array
    {
        $repository = $this->query?->getRepository();
        if (!$repository instanceof BaseCollection) {
            return $row;
        }

        foreach ($this->_containMap as $assoc) {
            if (!empty($assoc['matching'])) {
                continue;
            }

            $instance = $assoc['instance'];
            if (!$this->isNullableSingleAssociation($instance)) {
                continue;
            }

            if ($instance->getSource() !== $repository) {
                continue;
            }

            $propertyName = $instance->getProperty();
            if (!array_key_exists($propertyName, $row)) {
                $row[$propertyName] = null;
            }
        }

        return $row;
    }

    /**
     * Deconstructs a row into a hydrated document with associations.
     *
     * @param array<string, mixed> $row The converted row data.
     * @return \Cake\Datasource\EntityInterface
     */
    protected function groupResult(array $row): EntityInterface
    {
        $repository = $this->query?->getRepository();
        if (!$repository instanceof BaseCollection) {
            return new Document($row, ['source' => null]);
        }

        $row = $this->applySelectClause($row);

        $document = $repository->newEmptyDocument();
        $document->setSource($repository->getRegistryAlias());

        $results = [];
        $matching = [];

        foreach ($this->_containMap as $assoc) {
            $instance = $assoc['instance'];
            $propertyName = $instance->getProperty();

            if ($assoc['matching']) {
                $targetField = $this->matchingField($assoc, $propertyName);
                $junctionField = $this->matchingJunctionField($assoc, $propertyName);
                $fields = $assoc['config']['fields'] ?? null;
                if ($fields === false) {
                    unset($row[$targetField]);
                    if ($junctionField !== null) {
                        unset($row[$junctionField]);
                    }

                    continue;
                }

                if (!array_key_exists($targetField, $row)) {
                    continue;
                }

                if (
                    $instance instanceof Embedded
                    && is_array($row[$targetField])
                    && array_is_list($row[$targetField])
                ) {
                    unset($row[$targetField]);

                    continue;
                }

                $target = $instance->getTarget();
                $matching[$assoc['nestKey']] = $this->hydrateRow((array)$row[$targetField], $target);

                if ($instance instanceof BelongsToMany && $junctionField !== null && isset($row[$junctionField])) {
                    $junction = $instance->junction();
                    $selected = $this->selectMatchingJunctionRow(
                        (array)$row[$junctionField],
                        $instance,
                        $matching[$assoc['nestKey']],
                    );
                    if ($selected !== null) {
                        $matching[$junction->getAlias()] = $this->hydrateRow($selected, $junction);
                    }

                    unset($row[$junctionField]);
                }

                unset($row[$targetField]);
                continue;
            }

            if (!empty($assoc['external'])) {
                continue;
            }

            if (!array_key_exists($propertyName, $row)) {
                if (
                    $this->isNullableSingleAssociation($instance)
                    && $instance->getSource() === $repository
                ) {
                    $results[$propertyName] = null;
                }

                continue;
            }

            if (
                $instance instanceof BelongsToMany
                && in_array($propertyName, $this->dualMatchingProperties(), true)
            ) {
                continue;
            }

            if ($instance instanceof Embedded) {
                $results[$propertyName] = $instance->hydrateEmbedded($row[$propertyName], $document, $assoc['config']);
                continue;
            }

            $target = $instance->getTarget();
            if ($instance instanceof HasMany) {
                $results[$propertyName] = array_map(
                    fn(mixed $item): EntityInterface => $this->hydrateRow((array)$item, $target),
                    (array)$row[$propertyName],
                );
            } elseif ($instance instanceof BelongsToMany) {
                $junctionKey = '_join_' . $propertyName;
                $junctionRows = (array)($row[$junctionKey] ?? []);
                $junction = $instance->junction();

                $junctionProperty = $instance->getJunctionProperty();
                $reciprocalProperty = null;
                if ($instance->getThrough() !== null && $target->hasAssociation($junction->getAlias())) {
                    $reciprocalProperty = $target->getAssociation($junction->getAlias())->getProperty();
                }

                $junctionMap = [];
                $junctionLists = [];
                foreach ($junctionRows as $junctionRow) {
                    $junctionRow = (array)$junctionRow;
                    $joinKey = $instance->junctionKey($junctionRow);
                    if ($joinKey === null) {
                        continue;
                    }

                    unset($junctionRow['_id']);
                    $junctionDoc = $this->hydrateRow($junctionRow, $junction);
                    $junctionMap[$joinKey] = $junctionDoc;
                    $junctionLists[$joinKey][] = $junctionDoc;
                }

                $results[$propertyName] = array_map(
                    function (mixed $item) use ($instance, $target, $junctionMap, $junctionLists, $junctionProperty, $reciprocalProperty): EntityInterface {
                        $tag = $this->hydrateRow((array)$item, $target);
                        $joinKey = $instance->targetKey($tag);
                        if ($joinKey === null || !isset($junctionMap[$joinKey])) {
                            return $tag;
                        }

                        $tag->set($junctionProperty, $junctionMap[$joinKey], ['guard' => false]);
                        if ($reciprocalProperty !== null && $reciprocalProperty !== $junctionProperty) {
                            $tag->set($reciprocalProperty, $junctionLists[$joinKey], ['guard' => false]);
                        }

                        return $tag;
                    },
                    (array)$row[$propertyName],
                );

                unset($row[$junctionKey]);
            } else {
                // A single-entity association with no match stays `null`
                // (cake parity) instead of hydrating an empty document.
                $results[$propertyName] = $row[$propertyName] === null
                    ? null
                    : $this->hydrateRow((array)$row[$propertyName], $target);
            }
        }

        foreach (array_keys($results) as $propertyName) {
            unset($row[$propertyName]);
        }

        $document->patch($row + $results, ['guard' => false]);

        foreach ($results as $value) {
            $this->cleanNestedEntity($value);
        }

        if ($matching !== []) {
            $document->set('_matchingData', $matching);
            foreach ($matching as $matched) {
                $this->cleanNestedEntity($matched);
            }
        }

        $document->clean();
        $document->setNew(false);

        if ($this->query?->isReadOnly() && $document instanceof Document) {
            $document->markReadOnly();
        }

        return $document;
    }

    /**
     * Marks a nested association value clean after root patch.
     *
     * `patch()` can dirty contained documents loaded through in-pipeline
     * `$lookup`; external select loaders attach via `set()` instead.
     *
     * @param mixed $value A nested entity or list of entities.
     * @return void
     */
    protected function cleanNestedEntity(mixed $value): void
    {
        if ($value instanceof EntityInterface) {
            $value->clean();

            return;
        }

        if (!is_array($value)) {
            return;
        }

        foreach ($value as $item) {
            if ($item instanceof EntityInterface) {
                $item->clean();
            }
        }
    }

    /**
     * Hydrates a single associated row into a document.
     *
     * Query results must not go through {@see \Crustum\Mongo\ODM\Marshaller}:
     * `newDocument()` mass-assigns with `guard` true, which drops inaccessible
     * fields such as `_id` on baked documents. Cake's ResultSetFactory
     * constructs entities with `guard` false for the same reason.
     *
     * @param array<string, mixed> $row The row data.
     * @param \Crustum\Mongo\ODM\BaseCollection $repository The target repository.
     * @return \Cake\Datasource\EntityInterface
     */
    protected function hydrateRow(array $row, BaseCollection $repository): EntityInterface
    {
        $row = $this->convertRowWith($row, $repository);
        $class = $repository->getDocumentClass();

        return new $class($row, [
            'useSetters' => false,
            'markClean' => true,
            'markNew' => false,
            'guard' => false,
            'source' => $repository->getRegistryAlias(),
        ]);
    }

    /**
     * Moves matching association rows into `_matchingData` on an unhydrated row.
     *
     * Matching pipelines expose the joined row under the association property;
     * unhydrated output nests it under `_matchingData.<Alias>` (hydrated rows
     * do this in `groupResult()`).
     *
     * @param array<string, mixed> $row The converted row data.
     * @return array<string, mixed>
     */
    protected function applyMatchingData(array $row): array
    {
        foreach ($this->_containMap as $assoc) {
            if (empty($assoc['matching'])) {
                continue;
            }

            $instance = $assoc['instance'];
            $propertyName = $instance->getProperty();
            $targetField = $this->matchingField($assoc, $propertyName);
            $junctionField = $this->matchingJunctionField($assoc, $propertyName);
            $negateMatch = (bool)($assoc['config']['negateMatch'] ?? false);
            $fields = $assoc['config']['fields'] ?? null;

            if (!array_key_exists($targetField, $row)) {
                if ($junctionField !== null && array_key_exists($junctionField, $row)) {
                    unset($row[$junctionField]);
                }

                continue;
            }

            $sharedKey = $targetField === $propertyName
                && in_array($propertyName, $this->dualMatchingProperties(), true);

            if ($negateMatch) {
                if ($junctionField !== null) {
                    unset($row[$junctionField]);
                }

                unset($row[$targetField]);
                continue;
            }

            if ($row[$targetField] === null || $row[$targetField] === []) {
                if (!$sharedKey) {
                    unset($row[$targetField]);
                    if ($junctionField !== null) {
                        unset($row[$junctionField]);
                    }
                }

                continue;
            }

            if (
                $instance instanceof Embedded
                && is_array($row[$targetField])
                && array_is_list($row[$targetField])
            ) {
                unset($row[$targetField]);

                continue;
            }

            // `joinWith`/`innerJoinWith` matching with `fields => false` is a
            // filter only: the joined row is not exposed (cake parity). An
            // explicit `select()` in the builder re-enables it via `fields`.
            if ($fields === false) {
                if (!$sharedKey) {
                    unset($row[$targetField]);
                    if ($junctionField !== null) {
                        unset($row[$junctionField]);
                    }
                }

                continue;
            }

            $matchingKey = $assoc['nestKey'];
            $row['_matchingData'][$matchingKey] = $row[$targetField];
            unset($row[$targetField]);

            if ($instance instanceof BelongsToMany && $junctionField !== null && isset($row[$junctionField])) {
                $junction = $instance->junction();
                $matched = $row['_matchingData'][$matchingKey];
                $selected = $this->selectMatchingJunctionRow((array)$row[$junctionField], $instance, $matched);

                $row['_matchingData'][$junction->getAlias()] = $selected;
                unset($row[$junctionField]);
            }
        }

        return $row;
    }

    /**
     * Selects the single junction row belonging to a matched target row.
     *
     * The matching junction `$lookup` loads every link of the parent, so the
     * row matching the unwound target (by target foreign key) wins; the first
     * row is the fallback (cake parity with the unhydrated path). The junction
     * `_id` is stripped — `_matchingData` carries link values, not identity.
     *
     * @param array<array-key, mixed> $junctionRows Raw junction rows.
     * @param \Crustum\Mongo\ODM\Association\BelongsToMany $association The association.
     * @param \Cake\Datasource\EntityInterface|array<string, mixed>|null $matched The matched target row.
     * @return array<string, mixed>|null The selected junction row, if any.
     */
    protected function selectMatchingJunctionRow(
        array $junctionRows,
        BelongsToMany $association,
        EntityInterface|array|null $matched,
    ): ?array {
        if ($junctionRows === []) {
            return null;
        }

        $matchedKey = $matched === null ? null : $association->targetKey($matched);

        $selected = null;
        foreach ($junctionRows as $junctionRow) {
            $junctionRow = (array)$junctionRow;
            $key = $association->junctionKey($junctionRow);
            if ($matchedKey !== null && $key !== null && $key === $matchedKey) {
                $selected = $junctionRow;
                break;
            }
        }

        $selected ??= (array)reset($junctionRows);

        unset($selected['_id']);

        return $selected;
    }

    /**
     * Properties that are both `matching()`ed and `contain()`ed.
     *
     * @return list<string>
     */
    protected function dualMatchingProperties(): array
    {
        $matching = [];
        foreach ($this->_containMap as $assoc) {
            if (!empty($assoc['matching'])) {
                $matching[] = $assoc['instance']->getProperty();
            }
        }

        $dual = [];
        foreach ($this->_containMap as $assoc) {
            if (empty($assoc['matching']) && in_array($assoc['instance']->getProperty(), $matching, true)) {
                $dual[] = $assoc['instance']->getProperty();
            }
        }

        return array_values(array_unique($dual));
    }

    /**
     * Pipeline field that holds a matching association's target row.
     *
     * A matching + contain on the same BTM alias keeps the contain under the
     * short property name and the matching under a distinct `$lookup.as`
     * (`__matching_<property>`), so hydration must read the row from the
     * matching alias rather than the property.
     *
     * @param array<string, mixed> $assoc The contain-map entry.
     * @param string $propertyName The association property.
     * @return string
     */
    protected function matchingField(array $assoc, string $propertyName): string
    {
        return (string)($assoc['config']['lookupAlias'] ?? $propertyName);
    }

    /**
     * Pipeline field that holds a matching BTM's junction rows.
     *
     * @param array<string, mixed> $assoc The contain-map entry.
     * @param string $propertyName The association property.
     * @return string|null
     */
    protected function matchingJunctionField(array $assoc, string $propertyName): ?string
    {
        if (isset($assoc['config']['lookupJoinAlias'])) {
            return (string)$assoc['config']['lookupJoinAlias'];
        }

        return $assoc['instance'] instanceof BelongsToMany ? '_join_' . $propertyName : null;
    }

    /**
     * Deconstructs belongsToMany join data on an unhydrated row.
     *
     * Lookup pipelines expose the joined target rows under the property and the
     * junction rows under `_join_<property>`. Hydration handles this in
     * `groupResult()`; arrays must resolve `_joinData` the same way and drop
     * the intermediate `_join_` field.
     *
     * @param array<string, mixed> $row The converted row data.
     * @return array<string, mixed>
     */
    protected function deconstructBelongsToMany(array $row): array
    {
        foreach ($this->_containMap as $assoc) {
            if (!empty($assoc['matching']) || !empty($assoc['external'])) {
                continue;
            }

            $instance = $assoc['instance'];
            if (!$instance instanceof BelongsToMany) {
                continue;
            }

            $propertyName = $instance->getProperty();
            if (!array_key_exists($propertyName, $row)) {
                continue;
            }

            $junctionKey = '_join_' . $propertyName;
            $junctionRows = (array)($row[$junctionKey] ?? []);
            $junction = $instance->junction();
            $target = $instance->getTarget();
            $junctionProperty = $instance->getJunctionProperty();
            $junctionMap = [];
            foreach ($junctionRows as $junctionRow) {
                $junctionRow = $this->convertRowWith((array)$junctionRow, $junction);
                unset($junctionRow['_id']);
                $joinKey = $instance->junctionKey($junctionRow);
                if ($joinKey === null) {
                    continue;
                }

                $junctionMap[$joinKey] = $junctionRow;
            }

            $tags = (array)($row[$propertyName] ?? []);
            $row[$propertyName] = array_map(
                function (mixed $item) use ($instance, $target, $junctionMap, $junctionProperty): mixed {
                    $item = $this->convertRowWith(is_array($item) ? $item : (array)$item, $target);
                    $joinKey = $instance->targetKey($item);
                    if ($joinKey !== null && isset($junctionMap[$joinKey])) {
                        $item[$junctionProperty] = $junctionMap[$joinKey];
                    }

                    return $item;
                },
                $tags,
            );

            unset($row[$junctionKey]);
        }

        return $row;
    }

    /**
     * Returns the number of rows buffered in this result set.
     *
     * Counts the buffered rows (mirroring cake's BufferedIterator::count), not
     * the total documents matching the query — the latter is available via
     * `SelectQuery::count()`. Counting the buffer avoids re-hitting Mongo.
     *
     * @return int
     */
    public function count(): int
    {
        $inner = $this->getInnerIterator();
        if ($inner instanceof Countable) {
            return $inner->count();
        }

        return count($this->toArray());
    }

    /**
     * Returns the total element count of a paginated `$facet` result.
     *
     * Delegates to the database result set so the facet unwrapping lives in
     * exactly one place.
     *
     * @return int
     * @throws \InvalidArgumentException When the rows are not a paginated facet shape.
     */
    public function totalElements(): int
    {
        return DatabaseResultSet::totalElementsForRows($this->toArray());
    }

    /**
     * Returns the total page count for a paginated `$facet` result.
     *
     * Delegates to the database result set so the facet unwrapping lives in
     * exactly one place.
     *
     * @param int $perPage The page size.
     * @return int
     * @throws \InvalidArgumentException When the rows are not a paginated facet shape.
     */
    public function totalPages(int $perPage): int
    {
        return DatabaseResultSet::totalPagesForRows($this->toArray(), $perPage);
    }

    /**
     * Returns an array for serializing this object.
     *
     * Hydrated values are stored so unserializing preserves Documents. Keys are
     * preserved (no `array_values()`) so formatter results such as
     * `find('list')` / `combine()` keep their associative keys across a cache
     * round-trip.
     *
     * @return array<array-key, mixed>
     */
    public function __serialize(): array
    {
        return $this->toArray();
    }

    /**
     * Rebuilds the ResultSet instance.
     *
     * @param array<int, mixed> $data Data array.
     * @return void
     */
    public function __unserialize(array $data): void
    {
        $this->__construct($data);
    }

    /**
     * Returns an array that can be used to describe the internal state of this
     * object for developers.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $items = $this->toArray();

        return [
            'count' => count($items),
            'items' => $items,
        ];
    }
}
