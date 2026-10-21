<?php
declare(strict_types=1);

namespace Crustum\Mongo\ODM\Association;

use Cake\Datasource\EntityInterface;
use Cake\Validation\Validator;
use Closure;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\QueryBuilder;
use Crustum\Mongo\ODM\Association;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Document;
use InvalidArgumentException;
use MongoDB\BSON\ObjectId;
use MongoDB\Model\BSONArray;
use MongoDB\Model\BSONDocument;
use Override;

/**
 * Base class for associations stored inside the source document.
 *
 * Embedded associations never issue a secondary query and always use the
 * `embed` loading strategy.
 *
 * @see cake60/src/ORM/Association/HasOne.php
 * @see cake60/src/ORM/Association/HasMany.php
 */
abstract class Embedded extends Association
{
    use ArrayFilterExpressionTrait;

    /**
     * Appends the child to the embedded list without touching existing elements.
     */
    public const string SAVE_APPEND = 'append';

    /**
     * Replaces the matched embedded element (default, back-compat).
     */
    public const string SAVE_REPLACE = 'replace';

    /** The only supported strategy for embedded associations. */
    /**
     * @var array<string>
     */
    protected array $validStrategies = [self::STRATEGY_EMBED];

    /**
     * Parent field holding the embedded data (defaults to the property).
     *
     * @var string|null
     */
    protected ?string $localKey = null;

    /**
     * Identity field used to match embedded list elements for append/update/delete.
     *
     * Defaults to `_id` when not configured (back-compat). Mirrors JsonField
     * `idField` (`JsonFieldAssociation`) and Laravel auto-`_id` on embedded insert.
     *
     * @var string|null
     */
    protected ?string $idField = null;

    /**
     * Save strategy for embedded list writes.
     *
     * `replace` (default) updates the identity-matched element in place;
     * `append` pushes a new element even when the child already carries an
     * identity (event-log style lists). Mirrors `HasMany`/`BelongsToMany`
     * strategy members; Mongo already has atomic `push`/`$`.
     *
     * @var string
     */
    protected string $saveStrategy = self::SAVE_REPLACE;

    /**
     * Whether this association loads but never persists its property.
     *
     * Mirrors Doctrine `notSaved`: the property hydrates normally, but every
     * write path skips it — insert/update data, the root-save gate, and the
     * child-scoped write methods are no-ops. In-memory mutations stay in
     * memory.
     *
     * @var bool
     */
    protected bool $notSaved = false;

    /**
     * Validator (or validator builder) for the embedded children.
     *
     * @var \Cake\Validation\Validator|\Closure|null
     */
    protected mixed $embeddedValidator = null;

    /**
     * @inheritDoc
     */
    protected function options(array $options): void
    {
        if (isset($options['validator'])) {
            $this->setEmbeddedValidator($options['validator']);
        }

        if (isset($options['idField'])) {
            $this->setIdField($options['idField']);
        }

        if (isset($options['saveStrategy'])) {
            $this->setSaveStrategy((string)$options['saveStrategy']);
        }

        if (isset($options['notSaved'])) {
            $this->setNotSaved((bool)$options['notSaved']);
        }

        parent::options($options);
    }

    /**
     * Sets the local key (parent field holding the embedded data).
     *
     * @param string $localKey Field name on the parent document.
     * @return $this
     */
    public function setLocalKey(string $localKey): static
    {
        $this->localKey = $localKey;

        return $this;
    }

    /**
     * Gets the identity field used to match embedded list elements.
     *
     * Defaults to `_id` when not configured.
     *
     * @return string
     */
    public function getIdField(): string
    {
        return $this->idField ?? '_id';
    }

    /**
     * Sets the identity field used to match embedded list elements.
     *
     * @param string|null $idField Identity field name, or null to reset to `_id`.
     * @return $this
     */
    public function setIdField(?string $idField): static
    {
        $this->idField = $idField;

        return $this;
    }

    /**
     * Sets the strategy used when saving embedded children.
     *
     * @param string $strategy The save strategy (append or replace).
     * @return $this
     * @throws \InvalidArgumentException If the strategy is unsupported.
     */
    public function setSaveStrategy(string $strategy): static
    {
        if (!in_array($strategy, [self::SAVE_APPEND, self::SAVE_REPLACE], true)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid save strategy `%s`',
                $strategy,
            ));
        }

        $this->saveStrategy = $strategy;

        return $this;
    }

    /**
     * Gets the strategy used when saving embedded children.
     *
     * @return string
     */
    public function getSaveStrategy(): string
    {
        return $this->saveStrategy;
    }

    /**
     * Gets whether the root save of this association merges instead of rewriting.
     *
     * Polymorphism over type-switching: `BaseCollection::update()` asks each
     * association instead of hardcoding strategy knowledge, so the meaning of
     * the save strategy stays in the association layer. Base answer is `false`.
     *
     * @return bool
     */
    public function requiresMergeRootSave(): bool
    {
        return false;
    }

    /**
     * Gets whether this association never persists its property.
     *
     * @return bool
     */
    public function isNotSaved(): bool
    {
        return $this->notSaved;
    }

    /**
     * Configures whether this association never persists its property.
     *
     * @param bool $notSaved True to load the property without ever persisting it.
     * @return $this
     */
    public function setNotSaved(bool $notSaved = true): static
    {
        $this->notSaved = $notSaved;

        return $this;
    }

    /**
     * Gets the association owning the given parent document, if it is nested.
     *
     * A parent is nested when it is itself an embedded document carrying the
     * `embeddedParent` back-pointer. Conceptually this mirrors the
     * parent-relation lookup of reference ODMs, adapted to collection-level
     * associations: the parent instance is passed explicitly because the
     * association holds no bound parent model.
     *
     * @param \Cake\Datasource\EntityInterface $parent The parent document.
     * @return self|null The owning embedded association, or null for root documents.
     */
    protected function getParentAssociation(EntityInterface $parent): ?self
    {
        if (!$parent instanceof Document) {
            return null;
        }

        $marker = $parent->getEmbeddedParent();
        if ($marker === null) {
            return null;
        }

        return $marker['association'];
    }

    /**
     * Whether the given parent document is itself embedded in another document.
     *
     * @param \Cake\Datasource\EntityInterface $parent The parent document.
     * @return bool True when the parent carries an embedded back-pointer.
     */
    protected function isNested(EntityInterface $parent): bool
    {
        return $this->getParentAssociation($parent) instanceof self;
    }

    /**
     * Gets the dotted field path of this association from the root document.
     *
     * Single-level embeds return the local key (`addresses`); nested embeds
     * prepend each owning level (`addresses.options`). The chain is walked via
     * the `embeddedParent` back-pointers, so arbitrarily deep nesting resolves
     * without extra state.
     *
     * @param \Cake\Datasource\EntityInterface $parent The parent document.
     * @param string $glue Path segment separator.
     * @return string
     */
    protected function getNestedPath(EntityInterface $parent, string $glue = '.'): string
    {
        $association = $this->getParentAssociation($parent);
        if (!$association instanceof self) {
            return $this->getLocalKey();
        }

        $marker = $parent instanceof Document ? $parent->getEmbeddedParent() : null;
        if ($marker === null) {
            return $this->getLocalKey();
        }

        return $association->getNestedPath($marker['parent'], $glue) . $glue . $this->getLocalKey();
    }

    /**
     * Persists an embedded parent document upward through its owning chain.
     *
     * Top-down write: the mutated parent element is refreshed in place at its
     * owning level (forced `replace` semantics — the element already exists),
     * recursing until the root collection document performs the database
     * write. Flat `updateQuery()` calls against a non-root parent would match
     * no collection row, so they are never issued for nested parents.
     *
     * @param \Cake\Datasource\EntityInterface $parent The mutated parent document.
     * @return bool Whether the chain persist succeeded.
     */
    protected function persistParent(EntityInterface $parent): bool
    {
        if (!$parent instanceof Document) {
            return false;
        }

        $marker = $parent->getEmbeddedParent();
        if ($marker === null) {
            return false;
        }

        return $marker['association']->refreshChild($marker['parent'], $parent);
    }

    /**
     * Refreshes an existing embedded element in place, bypassing append.
     *
     * Chain-persist core: unlike `saveChild()`, this always updates the
     * identity-matched element because the element is known to exist at its
     * owning level. Recurses through `saveNested()` while the parent is
     * itself embedded; the root level issues the database write.
     *
     * @param \Cake\Datasource\EntityInterface $parent The owning document.
     * @param \Cake\Datasource\EntityInterface $child The element to refresh.
     * @return bool Whether the refresh succeeded.
     */
    protected function refreshChild(EntityInterface $parent, EntityInterface $child): bool
    {
        $data = $this->normalize($child instanceof Document ? $child->toArray() : (array)$child);

        $validator = $this->getEmbeddedValidator();
        if ($validator instanceof Validator) {
            $errors = $validator->validate($data, $child->isNew());
            if ($errors !== []) {
                $child->setErrors($errors);

                return false;
            }
        }

        $childId = $this->getEmbeddedId($data);
        if ($childId === null) {
            $childId = (string)new ObjectId();
            $data[$this->getIdField()] = $childId;
            $child->set($this->getIdField(), $childId);
        }

        if ($this->isNested($parent)) {
            return $this->saveNested($parent, $child, $data);
        }

        $source = $this->getSource();
        $parentKey = $this->parentKey();
        $parentId = $parent->get($parentKey);
        $localKey = $this->getLocalKey();

        $query = $source->updateQuery()
            ->update($source->getCollection())
            ->where([$parentKey => $parentId]);

        if ($this instanceof EmbedOne) {
            $query->set([$localKey => $data]);

            return $query->execute() !== false;
        }

        $query->where([$localKey . '.' . $this->getIdField() => $childId]);
        $query->set([$localKey . '.$' => $data]);

        return $query->execute() !== false;
    }

    /**
     * Reads the identity of one embedded list element, whatever its shape.
     *
     * Accepts hydrated `Document` instances and plain arrays (persisted or
     * patch values), so in-memory merges tolerate mixed lists.
     *
     * @param mixed $item The list element.
     * @return string|null The identity value, or null when unavailable.
     */
    protected function listItemId(mixed $item): ?string
    {
        $itemData = $item instanceof Document ? $item->toArray() : (array)$item;

        return $this->getEmbeddedId($itemData);
    }

    /**
     * Merges a child into an embedded list: replaces the identity-matched
     * element in place, or appends when no element matches.
     *
     * @param array<int|string, mixed> $list The current list value.
     * @param \Cake\Datasource\EntityInterface $child The child to merge.
     * @param string $childId The child identity.
     * @return array<int|string, mixed> The merged list.
     */
    protected function mergeChildIntoList(array $list, EntityInterface $child, string $childId): array
    {
        foreach ($list as $index => $item) {
            if ($this->listItemId($item) === $childId) {
                $list[$index] = $child;

                return array_values($list);
            }
        }

        $list[] = $child;

        return array_values($list);
    }

    /**
     * Removes a child from an embedded list by identity, or by instance and
     * value equality when no identity is available.
     *
     * @param array<int|string, mixed> $list The current list value.
     * @param string|null $childId The child identity, if present.
     * @param \Cake\Datasource\EntityInterface|null $child The child instance, if available.
     * @param array<string, mixed> $data The normalized child data.
     * @return array<int|string, mixed> The filtered list.
     */
    protected function removeChildFromList(
        array $list,
        ?string $childId,
        ?EntityInterface $child,
        array $data,
    ): array {
        if ($childId !== null) {
            return array_values(array_filter(
                $list,
                fn(mixed $item): bool => $this->listItemId($item) !== $childId,
            ));
        }

        return array_values(array_filter(
            $list,
            function (mixed $item) use ($child, $data): bool {
                if ($child instanceof EntityInterface && $item === $child) {
                    return false;
                }

                $itemData = $item instanceof Document ? $item->toArray() : (array)$item;

                return $this->normalize($itemData) !== $data;
            },
        ));
    }

    /**
     * Saves a child under a nested (embedded) parent document.
     *
     * The child is merged into the parent's in-memory value — attached as the
     * entity for `EmbedOne`, identity-matched replace-or-append for `EmbedMany`
     * — and the mutated parent is persisted upward via `persistParent()`.
     *
     * @param \Cake\Datasource\EntityInterface $parent The nested parent document.
     * @param \Cake\Datasource\EntityInterface $child The embedded child to save.
     * @param array<string, mixed> $data The normalized child data.
     * @return bool Whether the nested save succeeded.
     */
    protected function saveNested(EntityInterface $parent, EntityInterface $child, array $data): bool
    {
        $childId = $this->getEmbeddedId($data);
        if ($childId === null) {
            $childId = (string)new ObjectId();
            $data[$this->getIdField()] = $childId;
            $child->set($this->getIdField(), $childId);
        }

        $localKey = $this->getLocalKey();
        if ($this instanceof EmbedOne) {
            $parent->set($localKey, $child);

            return $this->persistParent($parent);
        }

        $parent->set($localKey, $this->mergeChildIntoList((array)$parent->get($localKey), $child, $childId));

        return $this->persistParent($parent);
    }

    /**
     * Deletes a child under a nested (embedded) parent document.
     *
     * The child is removed from the parent's in-memory value — field cleared
     * for `EmbedOne`, identity- or value-matched removal for `EmbedMany` —
     * and the mutated parent is persisted upward via `persistParent()`.
     *
     * @param \Cake\Datasource\EntityInterface $parent The nested parent document.
     * @param \Cake\Datasource\EntityInterface $child The embedded child to delete.
     * @param array<string, mixed> $data The normalized child data.
     * @param string|null $childId The child identity, if present.
     * @return bool Whether the nested delete succeeded.
     */
    protected function deleteNested(
        EntityInterface $parent,
        EntityInterface $child,
        array $data,
        ?string $childId,
    ): bool {
        $localKey = $this->getLocalKey();
        if ($this instanceof EmbedOne) {
            $parent->set($localKey, null);

            return $this->persistParent($parent);
        }

        $parent->set($localKey, $this->removeChildFromList((array)$parent->get($localKey), $childId, $child, $data));

        return $this->persistParent($parent);
    }

    /**
     * Clears the embedded field under a nested (embedded) parent document.
     *
     * @param \Cake\Datasource\EntityInterface $parent The nested parent document.
     * @return bool Whether the nested clear succeeded.
     */
    protected function clearNested(EntityInterface $parent): bool
    {
        if ($this instanceof EmbedOne) {
            $parent->set($this->getLocalKey(), null);
        } else {
            $parent->set($this->getLocalKey(), []);
        }

        return $this->persistParent($parent);
    }

    /**
     * Sets the validator for embedded children.
     *
     * @param \Cake\Validation\Validator|\Closure $validator Validator or `fn(Validator $v) => $v`.
     * @return $this
     */
    public function setEmbeddedValidator(Validator|Closure $validator): static
    {
        $this->embeddedValidator = $validator;

        return $this;
    }

    /**
     * Gets the validator for embedded children, building it lazily.
     *
     * @return \Cake\Validation\Validator|null
     */
    public function getEmbeddedValidator(): ?Validator
    {
        if ($this->embeddedValidator instanceof Validator) {
            return $this->embeddedValidator;
        }

        if ($this->embeddedValidator instanceof Closure) {
            $validator = new Validator();
            $this->embeddedValidator = ($this->embeddedValidator)($validator);
            if (!$this->embeddedValidator instanceof Validator) {
                $this->embeddedValidator = null;
            }

            return $this->embeddedValidator;
        }

        return null;
    }

    /**
     * Embedded data lives inside the source document, so the "target" is the
     * source collection itself.
     *
     * @return \Crustum\Mongo\ODM\BaseCollection
     */
    #[Override]
    public function getTarget(): BaseCollection
    {
        return $this->getSource();
    }

    /**
     * Embedded associations always hydrate in the root document.
     *
     * @return string
     */
    #[Override]
    public function getStrategy(): string
    {
        return self::STRATEGY_EMBED;
    }

    /**
     * Rejects non-embedded strategies.
     *
     * @param string $strategy Strategy name.
     * @return $this
     * @throws \InvalidArgumentException If the strategy is not `embed`.
     */
    #[Override]
    public function setStrategy(string $strategy): static
    {
        if ($strategy !== self::STRATEGY_EMBED) {
            throw new InvalidArgumentException('Embedded associations only support the embed strategy.');
        }

        return $this;
    }

    /**
     * Converts BSON containers into PHP arrays for hydration.
     *
     * @param mixed $value Value to normalize.
     * @return mixed
     */
    protected function normalize(mixed $value): mixed
    {
        if ($value instanceof BSONDocument || $value instanceof BSONArray) {
            return $value->getArrayCopy();
        }

        return $value;
    }

    /**
     * Hydrates one embedded document.
     *
     * @param array<string, mixed> $data Embedded data.
     * @param array<string, mixed> $options Hydration options.
     * @return \Crustum\Mongo\ODM\Document
     */
    protected function document(array $data, array $options): Document
    {
        $class = $this->getDocumentClass();
        $document = new $class($data, $options + ['markClean' => true, 'markNew' => false]);
        if (!$document instanceof Document) {
            throw new InvalidArgumentException('Embedded entity class must extend Document.');
        }

        return $document;
    }

    /**
     * Builds `$match` stages for `matching()` / `notMatching()` on the
     * embedded field.
     *
     * Embedded data lives in the parent document, so matching is a plain
     * `$match` on the field:
     * - `matching()` → the field is non-empty (`$exists` + `$ne` empty; with
     *   conditions an `$elemMatch`).
     * - `notMatching()` (negateMatch) → the field is absent/null/empty.
     *
     * @param array<string, mixed> $options Pipeline options (`matching`,
     *   `negateMatch`, `conditions`).
     * @return list<array<string, mixed>>
     */
    public function buildPipeline(array $options = []): array
    {
        $matching = (bool)($options['matching'] ?? false);
        $conditions = $options['conditions'] ?? [];
        if (!$matching && is_array($conditions) && $conditions !== [] && $this instanceof EmbedMany) {
            return $this->buildContainFilterPipeline($conditions);
        }

        if (!$matching) {
            return [];
        }

        $field = $this->getLocalKey();
        $negate = (bool)($options['negateMatch'] ?? false);
        $conditions = $options['conditions'] ?? [];
        $query = new QueryBuilder();
        $builder = new AggregationBuilder();

        if ($negate) {
            $builder->match($query->in($field, [null, []]));
        } elseif ($conditions !== []) {
            $builder->match($query->elemMatch($field, $conditions));
        } else {
            $builder->match(array_replace_recursive(
                $query->exists($field)->getConditions(),
                $query->notIn($field, [null, []])->getConditions(),
            ));
        }

        return $builder->getPipeline();
    }

    /**
     * Builds the `$filter` stage trimming an `EmbedMany` list for `contain()`
     * conditions.
     *
     * Contain never filters parents (Cake parity) — it trims the embedded
     * array server-side, leaving the parent rows untouched. A cond with no
     * match yields `[]` (present-empty, unlike `$elemMatch`, which omits the
     * field). Only `EmbedMany` lists are filtered; `EmbedOne` and `DBRef`
     * keep the plain-contain behavior.
     *
     * @param array<int|string, mixed> $conditions Contain conditions.
     * @return list<array<string, mixed>>
     */
    protected function buildContainFilterPipeline(array $conditions): array
    {
        $localKey = $this->getLocalKey();
        $builder = new AggregationBuilder();
        $builder->addFields()->field(
            $localKey,
            $builder->func()->filter(
                '$' . $localKey,
                'item',
                $this->buildItemFilter(
                    $conditions,
                    $builder,
                    stripPrefixes: [
                        $this->getAlias() . '.',
                        $this->getProperty() . '.',
                        $localKey . '.',
                    ],
                    mapIdToPrimaryKey: true,
                ),
            ),
        );

        return $builder->getPipeline();
    }

    /**
     * Gets the local key (parent field holding the embedded data).
     *
     * Defaults to the association property; overridable via `localKey`.
     *
     * @return string
     */
    public function getLocalKey(): string
    {
        return $this->localKey ?? $this->getProperty();
    }

    /**
     * Returns the source primary key as a single field name.
     *
     * @return string
     */
    protected function parentKey(): string
    {
        $key = $this->getSource()->getPrimaryKey();

        return is_array($key) ? ($key[0] ?? '_id') : $key;
    }

    /**
     * Saves a single embedded child to the parent document.
     *
     * Child-scoped persistence: updates only the embedded element, not the
     * whole parent. For EmbedMany this uses the positional `$` operator
     * (matched by the identity field); for EmbedOne it sets the whole field.
     * If the child has no identity yet, one is auto-generated (Laravel
     * `performInsert` parity) and written back onto the child entity so the
     * in-memory element is immediately addressable.
     *
     * Save strategy contract (`replace`|`append`, same member shape as
     * `HasMany`/`BelongsToMany`): `replace` (default) updates the matched
     * element in place; `append` (EmbedMany only) pushes a new element even
     * when the child already carries an identity — append-duplicate semantics
     * for event-log style lists. `EmbedOne` ignores the strategy (whole-field
     * set either way).
     *
     * When the parent is itself embedded, the child is merged into the
     * parent's in-memory value and persisted top-down through the owning
     * chain to the root collection document.
     *
     * @param \Cake\Datasource\EntityInterface $parent The parent document.
     * @param \Cake\Datasource\EntityInterface $child The embedded child to save.
     * @return bool
     */
    public function saveChild(EntityInterface $parent, EntityInterface $child): bool
    {
        if ($this->notSaved) {
            return true;
        }

        if ($parent instanceof Document && $parent->isReadOnly()) {
            throw new InvalidArgumentException(
                'Cannot save into a read-only parent: it was hydrated from a `readOnly()` query'
                . ' and is excluded from persistence.',
            );
        }

        $source = $this->getSource();
        $parentKey = $this->parentKey();
        $parentId = $parent->get($parentKey);
        $collection = $source->getCollection();
        $localKey = $this->getLocalKey();
        $data = $this->normalize($child instanceof Document ? $child->toArray() : (array)$child);

        $validator = $this->getEmbeddedValidator();
        if ($validator instanceof Validator) {
            $errors = $validator->validate($data, $child->isNew());
            if ($errors !== []) {
                $child->setErrors($errors);

                return false;
            }
        }

        if ($this->isNested($parent)) {
            return $this->saveNested($parent, $child, $data);
        }

        $query = $source->updateQuery()
            ->update($collection)
            ->where([$parentKey => $parentId]);

        if ($this instanceof EmbedOne) {
            $childId = $this->getEmbeddedId($data);
            if ($childId === null) {
                $childId = (string)new ObjectId();
                $data[$this->getIdField()] = $childId;
                $child->set($this->getIdField(), $childId);
            }

            $query->set([$localKey => $data]);

            return $query->execute() !== false;
        }

        $childId = $this->getEmbeddedId($data);
        if ($childId === null || $this->getSaveStrategy() === self::SAVE_APPEND) {
            if ($childId === null) {
                $childId = (string)new ObjectId();
                $data[$this->getIdField()] = $childId;
                $child->set($this->getIdField(), $childId);
            }

            $query->push([$localKey => $data]);

            return $query->execute() !== false;
        }

        $query->where([$localKey . '.' . $this->getIdField() => $childId]);
        $query->set([$localKey . '.$' => $data]);

        return $query->execute() !== false;
    }

    /**
     * Deletes a single embedded child from the parent document.
     *
     * For EmbedMany this pulls the element by the identity field (default
     * `_id`); for EmbedOne it unsets the field. When the child carries no
     * identity, the parent's in-memory list is filtered by value equality —
     * the positional/no-identity path, mirroring JsonField's no-`idField`
     * positional + value-equality delete.
     *
     * When the parent is itself embedded, the child is removed from the
     * parent's in-memory value and the mutation is persisted top-down
     * through the owning chain to the root collection document.
     *
     * @param \Cake\Datasource\EntityInterface $parent The parent document.
     * @param \Cake\Datasource\EntityInterface $child The embedded child to delete.
     * @return bool
     */
    public function deleteChild(EntityInterface $parent, EntityInterface $child): bool
    {
        if ($this->notSaved) {
            return true;
        }

        if ($parent instanceof Document && $parent->isReadOnly()) {
            throw new InvalidArgumentException(
                'Cannot delete from a read-only parent: it was hydrated from a `readOnly()` query'
                . ' and is excluded from persistence.',
            );
        }

        $source = $this->getSource();
        $parentKey = $this->parentKey();
        $parentId = $parent->get($parentKey);
        $collection = $source->getCollection();
        $localKey = $this->getLocalKey();
        $data = $this->normalize($child instanceof Document ? $child->toArray() : (array)$child);
        $childId = $this->getEmbeddedId($data);

        if ($this->isNested($parent)) {
            return $this->deleteNested($parent, $child, $data, $childId);
        }

        $query = $source->updateQuery()
            ->update($collection)
            ->where([$parentKey => $parentId]);

        if ($this instanceof EmbedOne) {
            $query->unset([$localKey]);

            return $query->execute() !== false;
        }

        if ($childId !== null) {
            $query->pull([$localKey => [$this->getIdField() => $childId]]);
        } else {
            $query->set([$localKey => array_values(array_filter(
                (array)$parent->get($localKey),
                fn(mixed $item): bool => $this->normalize((array)$item) !== $data,
            ))]);
        }

        return $query->execute() !== false;
    }

    /**
     * Clears the embedded field on the parent document.
     *
     * @param \Cake\Datasource\EntityInterface $parent The parent document.
     * @return bool
     */
    public function clearEmbedded(EntityInterface $parent): bool
    {
        if ($this->notSaved) {
            return true;
        }

        if ($parent instanceof Document && $parent->isReadOnly()) {
            throw new InvalidArgumentException(
                'Cannot clear a read-only parent: it was hydrated from a `readOnly()` query'
                . ' and is excluded from persistence.',
            );
        }

        if ($this->isNested($parent)) {
            return $this->clearNested($parent);
        }

        $source = $this->getSource();
        $parentKey = $this->parentKey();
        $parentId = $parent->get($parentKey);

        $query = $source->updateQuery()
            ->update($source->getCollection())
            ->where([$parentKey => $parentId]);

        if ($this instanceof EmbedOne) {
            $query->unset([$this->getLocalKey()]);
        } else {
            $query->set([$this->getLocalKey() => []]);
        }

        return $query->execute() !== false;
    }

    /**
     * Root-save write for `append` strategy `EmbedMany` lists.
     *
     * The root-save counterpart of `saveChild()`: when the list's root-save
     * strategy is `append`, the update dirty loop skips the field and this
     * method merges the in-memory list into the stored array — identity
     * matches replace in place, identity-less elements get an auto-generated
     * `ObjectId` and are appended, unmentioned stored elements are kept
     * (`HasMany::saveAssociated()` `append` contract). The merge issues one
     * whole-array `$set`; a merged list strictly equal to the stored list
     * writes nothing.
     *
     * Every other case stays the base no-op: `replace` root saves are written
     * whole by the update dirty loop, `EmbedOne` ignores the strategy, new
     * documents already persist their lists on insert, and `notSaved`
     * properties never persist (the save gate returns earlier too).
     *
     * @param \Cake\Datasource\EntityInterface $document The parent document.
     * @param array<string, mixed> $options Save options.
     * @return \Cake\Datasource\EntityInterface|false
     * @throws \InvalidArgumentException When the parent is read-only.
     */
    #[Override]
    public function saveAssociated(EntityInterface $document, array $options = []): EntityInterface|false
    {
        if (
            !$this instanceof EmbedMany
            || $this->getSaveStrategy() !== self::SAVE_APPEND
            || $this->notSaved
            || $document->isNew()
        ) {
            return $document;
        }

        if ($document instanceof Document && $document->isReadOnly()) {
            throw new InvalidArgumentException(
                'Cannot save a read-only parent: it was hydrated from a `readOnly()` query'
                . ' and is excluded from persistence.',
            );
        }

        $source = $this->getSource();
        $parentKey = $this->parentKey();
        $parentId = $document->get($parentKey);
        $localKey = $this->getLocalKey();
        $idField = $this->getIdField();

        $storedRow = $source->find()
            ->select([$localKey, '_id' => 0])
            ->where([$parentKey => $parentId])
            ->enableHydration(false)
            ->first();
        if ($storedRow === null) {
            return false;
        }

        $storedList = array_values((array)($storedRow[$localKey] ?? []));
        $mergedList = $storedList;
        $inMemoryList = (array)$document->get($this->getProperty());
        foreach ($inMemoryList as $child) {
            $data = $this->normalize($child instanceof Document ? $child->toArray() : (array)$child);
            $childId = $this->getEmbeddedId($data);
            if ($childId === null) {
                $childId = (string)new ObjectId();
                $data[$idField] = $childId;
                $child->set($idField, $childId);
                $mergedList[] = $data;

                continue;
            }

            $index = array_find_key(
                $mergedList,
                fn(mixed $row): bool => (string)($row[$idField] ?? '') === $childId,
            );
            if ($index === null) {
                $mergedList[] = $data;

                continue;
            }

            $mergedList[$index] = $data;
        }

        if ($mergedList === $storedList) {
            return $document;
        }

        $query = $source->updateQuery()
            ->update($source->getCollection())
            ->where([$parentKey => $parentId])
            ->set([$localKey => $mergedList]);

        return $query->execute() !== false ? $document : false;
    }

    /**
     * Attaches a child to the parent's in-memory embedded value.
     *
     * The in-memory counterpart of `saveChild()`: no query is issued.
     * `EmbedOne` sets the whole field; `EmbedMany` replaces the
     * identity-matched element in place or appends a new one (auto-generating
     * the identity when missing). The child back-pointer is set and the
     * association property is marked dirty, so a later root save persists the
     * graph in one write.
     *
     * @param \Cake\Datasource\EntityInterface $parent The parent document.
     * @param \Cake\Datasource\EntityInterface $child The embedded child to attach.
     * @return \Cake\Datasource\EntityInterface The attached child.
     */
    public function associate(EntityInterface $parent, EntityInterface $child): EntityInterface
    {
        if ($child instanceof Document) {
            $child->setEmbeddedParent($parent, $this);
        }

        $localKey = $this->getLocalKey();
        if ($this instanceof EmbedOne) {
            $data = $this->normalize($child instanceof Document ? $child->toArray() : (array)$child);
            if ($this->getEmbeddedId($data) === null) {
                $childId = (string)new ObjectId();
                $child->set($this->getIdField(), $childId);
            }

            $parent->set($localKey, $child);
            $parent->setDirty($this->getProperty(), true);

            return $child;
        }

        $data = $this->normalize($child instanceof Document ? $child->toArray() : (array)$child);
        $childId = $this->getEmbeddedId($data);
        if ($childId === null) {
            $childId = (string)new ObjectId();
            $child->set($this->getIdField(), $childId);
        }

        $parent->set($localKey, $this->mergeChildIntoList((array)$parent->get($localKey), $child, $childId));
        $parent->setDirty($this->getProperty(), true);

        return $child;
    }

    /**
     * Detaches a child from the parent's in-memory embedded value.
     *
     * The in-memory counterpart of `deleteChild()`: no query is issued.
     * `EmbedOne` clears the field; `EmbedMany` removes the identity-matched
     * element (or the identical instance when no identity is available) and
     * reindexes the list. The association property is marked dirty, so a
     * later root save persists the change in one write.
     *
     * @param \Cake\Datasource\EntityInterface $parent The parent document.
     * @param \Cake\Datasource\EntityInterface|string $childOrId The child entity or its identity value.
     * @return void
     */
    public function dissociate(EntityInterface $parent, EntityInterface|string $childOrId): void
    {
        $localKey = $this->getLocalKey();
        if ($this instanceof EmbedOne) {
            $parent->set($localKey, null);
            $parent->setDirty($this->getProperty(), true);

            return;
        }

        if (is_string($childOrId)) {
            $parent->set(
                $localKey,
                $this->removeChildFromList((array)$parent->get($localKey), $childOrId, null, []),
            );
            $parent->setDirty($this->getProperty(), true);

            return;
        }

        $data = $this->normalize($childOrId instanceof Document ? $childOrId->toArray() : (array)$childOrId);
        $childId = $this->getEmbeddedId($data);
        $parent->set(
            $localKey,
            $this->removeChildFromList((array)$parent->get($localKey), $childId, $childOrId, $data),
        );
        $parent->setDirty($this->getProperty(), true);
    }

    /**
     * Extracts the embedded child's identity from its data, if present.
     *
     * Reads the configured identity field (default `_id`).
     *
     * @param array<string, mixed> $data The child data.
     * @return string|null
     */
    protected function getEmbeddedId(array $data): ?string
    {
        $id = $data[$this->getIdField()] ?? null;
        if ($id instanceof ObjectId) {
            return (string)$id;
        }

        return $id !== null ? (string)$id : null;
    }

    /**
     * Embedded cascade is structural: the data lives inside the parent, so
     * deleting the parent removes it. `dependent` is a no-op and must not
     * issue any FK-based delete.
     *
     * Mongo-target concern only: reference cascade (`Association::cascadeDelete`
     * nullify/cascade on target documents) must not be copied to embedded
     * foreign-key-column ports, where the key lives inside the parent value
     * and deleting the parent must leave referenced rows untouched.
     *
     * @param \Cake\Datasource\EntityInterface $document The parent document.
     * @param array<string, mixed> $options Delete options.
     * @return bool
     */
    #[Override]
    public function cascadeDelete(EntityInterface $document, array $options = []): bool
    {
        return true;
    }

    /**
     * Hydrates the raw embedded value into a Document (or list of Documents).
     *
     * The embedded parent back-pointer is set so a child `$doc->save()` can
     * route to the root document's write.
     *
     * Named `hydrateEmbedded` (not `hydrate`) because `DBRef` (also an
     * Embedded) owns the `hydrate()` name with a different signature.
     *
     * @param mixed $raw The raw embedded value from the parent document.
     * @param \Cake\Datasource\EntityInterface $parent The parent document.
     * @param array<string, mixed> $options Hydration options.
     * @return mixed
     */
    public function hydrateEmbedded(mixed $raw, EntityInterface $parent, array $options = []): mixed
    {
        $value = $this->normalize($raw);

        return $value === null ? null : $this->embeddedDocument((array)$value, $parent, $options);
    }

    /**
     * Hydrates one embedded document with the parent back-pointer set.
     *
     * @param array<string, mixed> $data Embedded data.
     * @param \Cake\Datasource\EntityInterface $parent The parent document.
     * @param array<string, mixed> $options Hydration options.
     * @return \Crustum\Mongo\ODM\Document
     */
    protected function embeddedDocument(array $data, EntityInterface $parent, array $options): Document
    {
        $document = $this->document($data, $options);
        $document->setEmbeddedParent($parent, $this);

        return $document;
    }
}
