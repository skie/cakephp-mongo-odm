<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db;

use BadMethodCallException;
use Crustum\Mongo\Migration\Db\Action\AddField;
use Crustum\Mongo\Migration\Db\Action\AddIndex;
use Crustum\Mongo\Migration\Db\Action\ChangeField;
use Crustum\Mongo\Migration\Db\Action\CreateCollection;
use Crustum\Mongo\Migration\Db\Action\DropCollection;
use Crustum\Mongo\Migration\Db\Action\DropIndex;
use Crustum\Mongo\Migration\Db\Action\RemoveField;
use Crustum\Mongo\Migration\Db\Action\RenameCollection;
use Crustum\Mongo\Migration\Db\Action\RenameField;
use Crustum\Mongo\Migration\Db\Action\SetValidator;
use Crustum\Mongo\Migration\Db\Adapter\AdapterInterface;
use Crustum\Mongo\Migration\Db\Plan\Intent;
use Crustum\Mongo\Migration\Db\Plan\Plan;
use RuntimeException;

/**
 * Fluent collection builder for migrations.
 *
 * Mirrors `Migrations\Db\Table` for MongoDB: pending changes accumulate on the
 * object and are turned into an `Intent` + `Plan` when `create()` or `update()`
 * runs:
 *
 * ```php
 * $this->collection('users')
 *     ->addField('username', 'string')
 *     ->addField('email', 'string')
 *     ->addIndex(['email'], ['unique' => true])
 *     ->create();
 * ```
 *
 * Field declarations are validated `FieldDefinition` objects (unknown types
 * and options throw). `update()` pre-merges declarations into the live
 * validator and captures pre-images, so `Plan::execute()` performs no reads.
 *
 * @rewritten-from \Migrations\Db\Table
 */
class Collection
{
    /**
     * Collection name.
     *
     * @var string
     */
    protected string $name;

    /**
     * Collection creation options.
     *
     * @var array<string, mixed>
     */
    protected array $options = [];

    /**
     * The adapter.
     *
     * @var \Crustum\Mongo\Migration\Db\Adapter\AdapterInterface|null
     */
    protected ?AdapterInterface $adapter = null;

    /**
     * Field definitions to add, keyed by field name.
     *
     * @var array<string, \Crustum\Mongo\Migration\Db\FieldDefinition>
     */
    protected array $fields = [];

    /**
     * Field definitions to change, keyed by field name.
     *
     * @var array<string, \Crustum\Mongo\Migration\Db\FieldDefinition>
     */
    protected array $changedFields = [];

    /**
     * Field definitions removed in this builder session, for inversion.
     *
     * @var array<string, \Crustum\Mongo\Migration\Db\FieldDefinition>
     */
    protected array $removedDefinitions = [];

    /**
     * Index definitions keyed by index name.
     *
     * @var array<string, array<string, mixed>>
     */
    protected array $indexes = [];

    /**
     * The `$jsonSchema` validator, if set.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $validator = null;

    /**
     * Fields marked for removal (update).
     *
     * @var array<string, true>
     */
    protected array $removedFields = [];

    /**
     * Field renames in declaration order (update).
     *
     * @var list<array{from: string, to: string}>
     */
    protected array $fieldRenames = [];

    /**
     * Indexes marked for removal (update).
     *
     * @var array<string, true>
     */
    protected array $droppedIndexes = [];

    /**
     * Pending collection rename, if any.
     *
     * @var \Crustum\Mongo\Migration\Db\Action\RenameCollection|null
     */
    protected ?RenameCollection $rename = null;

    /**
     * Whether the collection is being dropped.
     *
     * @var bool
     */
    protected bool $drop = false;

    /**
     * Whether the collection is being updated (existing collection).
     *
     * @var bool
     */
    protected bool $updating = false;

    /**
     * Constructor.
     *
     * @param string $name Collection name
     * @param array<string, mixed> $options Collection creation options
     * @param \Crustum\Mongo\Migration\Db\Adapter\AdapterInterface|null $adapter Database adapter
     */
    public function __construct(string $name, array $options = [], ?AdapterInterface $adapter = null)
    {
        $this->name = $name;
        $this->options = $options;

        if ($adapter instanceof AdapterInterface) {
            $this->setAdapter($adapter);
        }
    }

    /**
     * Gets the collection name.
     *
     * @return string
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Gets the collection options.
     *
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * Sets the database adapter.
     *
     * @param \Crustum\Mongo\Migration\Db\Adapter\AdapterInterface $adapter Database adapter
     * @return $this
     */
    public function setAdapter(AdapterInterface $adapter): static
    {
        $this->adapter = $adapter;

        return $this;
    }

    /**
     * Gets the database adapter.
     *
     * @throws \RuntimeException
     * @return \Crustum\Mongo\Migration\Db\Adapter\AdapterInterface
     */
    public function getAdapter(): AdapterInterface
    {
        if (!$this->adapter instanceof AdapterInterface) {
            throw new RuntimeException('There is no database adapter set yet, cannot proceed');
        }

        return $this->adapter;
    }

    /**
     * Does the collection have pending actions?
     *
     * @return bool
     */
    public function hasPendingActions(): bool
    {
        return $this->drop
            || $this->rename instanceof RenameCollection
            || $this->fields !== []
            || $this->changedFields !== []
            || $this->removedFields !== []
            || $this->fieldRenames !== []
            || $this->indexes !== []
            || $this->droppedIndexes !== []
            || $this->validator !== null;
    }

    /**
     * Does the collection exist?
     *
     * @return bool
     */
    public function exists(): bool
    {
        return $this->getAdapter()->hasCollection($this->getName());
    }

    /**
     * Marks the collection for dropping.
     *
     * @return $this
     */
    public function drop(): static
    {
        $this->drop = true;

        return $this;
    }

    /**
     * Marks the collection for renaming.
     *
     * The rename executes on `update()`; combining it with `create()` throws.
     *
     * @param string $to New collection name
     * @param bool $dropTarget Whether to drop an existing target first
     * @return $this
     */
    public function rename(string $to, bool $dropTarget = false): static
    {
        $this->rename = new RenameCollection($this->getName(), $to, $dropTarget);

        return $this;
    }

    /**
     * Creates the collection or saves the pending changes.
     *
     * Creates when the collection does not exist, updates otherwise.
     *
     * @return void
     */
    public function save(): void
    {
        if ($this->exists()) {
            $this->update();
        } else {
            $this->create();
        }
    }

    /**
     * Removes all documents while keeping the collection and its indexes.
     *
     * @return int The number of deleted documents
     */
    public function truncate(): int
    {
        $result = $this->getAdapter()->getCollection($this->getName())->deleteMany([]);

        return $result->getDeletedCount();
    }

    /**
     * Updates the collection with all pending actions.
     *
     * Applies the pending changes (fields, validator, indexes) to an existing
     * collection, merging new fields into the current validator. Pre-images
     * are captured so the plan stays pure and invertible.
     *
     * @throws \RuntimeException When the collection does not exist
     * @return void
     */
    public function update(): void
    {
        if (!$this->exists()) {
            throw new RuntimeException(sprintf(
                'Cannot update collection `%s`: it does not exist. Did you mean create()?',
                $this->getName(),
            ));
        }

        $this->updating = true;
        $this->execute($this->buildUpdateIntent());
        $this->reset();
    }

    /**
     * Adds a field definition.
     *
     * Alias of `addColumn()` for SQL-style migrations.
     *
     * Type is a canonical Mongo type name (string, objectid, integer, boolean,
     * date, decimal128, hash, collection, …). Unknown types and unknown
     * options throw instead of defaulting silently.
     *
     * @param string $name Field name
     * @param string|null $type Field type
     * @param array<string, mixed> $options Field options (null, default, length, …)
     * @return $this
     */
    public function addField(string $name, ?string $type = null, array $options = []): static
    {
        $this->fields[$name] = FieldDefinition::fromOptions(
            $name,
            $type ?? 'string',
            ['null' => (bool)($options['null'] ?? false)] + $options,
        );
        unset($this->removedFields[$name], $this->removedDefinitions[$name]);

        return $this;
    }

    /**
     * Adds a field definition.
     *
     * SQL-style alias of `addField()` so migrations written like
     * `->addColumn('username', 'string')` work unchanged.
     *
     * @param string $name Field name
     * @param string|null $type Field type
     * @param array<string, mixed> $options Field options (null, default, length, …)
     * @return $this
     */
    public function addColumn(string $name, ?string $type = null, array $options = []): static
    {
        return $this->addField($name, $type, $options);
    }

    /**
     * Changes a field definition.
     *
     * Unlike `addField()`, the intent node is a `ChangeField`, so reversals
     * and dry-run previews distinguish a change from an addition. When
     * `$type` is null the previously declared type is kept.
     *
     * @param string $name Field name
     * @param string|null $type New field type, if changing
     * @param array<string, mixed> $options New field options
     * @return $this
     */
    public function changeField(string $name, ?string $type = null, array $options = []): static
    {
        $type ??= $this->changedFields[$name]->type ?? $this->fields[$name]->type ?? 'string';

        $this->changedFields[$name] = FieldDefinition::fromOptions(
            $name,
            $type,
            ['null' => (bool)($options['null'] ?? false)] + $options,
        );

        return $this;
    }

    /**
     * Removes a field definition.
     *
     * When applied via `update()`, the field is dropped from the validator.
     *
     * @param string $name Field name
     * @return $this
     */
    public function removeField(string $name): static
    {
        if (isset($this->fields[$name])) {
            $this->removedDefinitions[$name] = $this->fields[$name];
            unset($this->fields[$name]);
        } elseif (isset($this->changedFields[$name])) {
            $this->removedDefinitions[$name] = $this->changedFields[$name];
            unset($this->changedFields[$name]);
        }
        unset($this->fields[$name], $this->changedFields[$name]);
        $this->removedFields[$name] = true;

        return $this;
    }

    /**
     * Renames a field, preserving its definition and (on `update()`) its data.
     *
     * @param string $from Current field name
     * @param string $to New field name
     * @return $this
     */
    public function renameField(string $from, string $to): static
    {
        if ($from === '' || $to === '' || $from === $to) {
            throw new RuntimeException(sprintf(
                'Cannot rename field `%s` to `%s`: names must be non-empty and different.',
                $from,
                $to,
            ));
        }

        foreach (['fields', 'changedFields'] as $map) {
            if (isset($this->{$map}[$from])) {
                $definition = $this->{$map}[$from];
                unset($this->{$map}[$from]);
                $this->{$map}[$to] = new FieldDefinition(
                    name: $to,
                    type: $definition->type,
                    nullable: $definition->nullable,
                    default: $definition->default,
                    items: $definition->items,
                    properties: $definition->properties,
                    enum: $definition->enum,
                    description: $definition->description,
                    required: $definition->required,
                    length: $definition->length,
                );
            }
        }
        if (isset($this->removedFields[$from])) {
            unset($this->removedFields[$from]);
            $this->removedFields[$to] = true;
        }
        $this->fieldRenames[] = ['from' => $from, 'to' => $to];

        return $this;
    }

    /**
     * Checks whether a field is defined.
     *
     * @param string $name Field name
     * @return bool
     */
    public function hasField(string $name): bool
    {
        return isset($this->fields[$name]) || isset($this->changedFields[$name]);
    }

    /**
     * Returns a field definition, if declared in this builder.
     *
     * @param string $name Field name
     * @return \Crustum\Mongo\Migration\Db\FieldDefinition|null
     */
    public function getField(string $name): ?FieldDefinition
    {
        return $this->changedFields[$name] ?? $this->fields[$name] ?? null;
    }

    /**
     * Returns all field definitions declared in this builder.
     *
     * @return array<string, \Crustum\Mongo\Migration\Db\FieldDefinition>
     */
    public function getFields(): array
    {
        return $this->changedFields + $this->fields;
    }

    /**
     * Checks whether an index is pending in this builder.
     *
     * @param string $indexName Index name
     * @return bool
     */
    public function hasIndex(string $indexName): bool
    {
        return isset($this->indexes[$indexName]);
    }

    /**
     * Checks whether an explicit validator is pending in this builder.
     *
     * @return bool
     */
    public function hasValidator(): bool
    {
        return $this->validator !== null;
    }

    /**
     * Returns the explicit validator pending in this builder, if any.
     *
     * @return array<string, mixed>|null
     */
    public function getValidator(): ?array
    {
        return $this->validator;
    }

    /**
     * Adds an index.
     *
     * @param array<string, int>|array<string>|string $key Index key(s) or field name(s)
     * @param array<string, mixed> $options Index options (unique, sparse, name, …)
     * @return $this
     */
    public function addIndex(array|string $key, array $options = []): static
    {
        if (is_string($key)) {
            $key = [$key];
        }

        if (array_is_list($key)) {
            $key = array_fill_keys($key, 1);
        }

        $indexName = $options['name'] ?? $this->defaultIndexName($key);
        $this->indexes[$indexName] = [
            'key' => $key,
            'options' => $options,
        ];

        return $this;
    }

    /**
     * Removes an index.
     *
     * When applied via `update()`, the index is dropped.
     *
     * @param string $indexName Index name
     * @return $this
     */
    public function removeIndex(string $indexName): static
    {
        unset($this->indexes[$indexName]);
        $this->droppedIndexes[$indexName] = true;

        return $this;
    }

    /**
     * Sets the `$jsonSchema` validator.
     *
     * @param array<string, mixed> $validator The `$jsonSchema` rules
     * @return $this
     */
    public function setValidator(array $validator): static
    {
        $this->validator = $validator;

        return $this;
    }

    /**
     * Creates the collection (or drops it) with all pending actions.
     *
     * @throws \RuntimeException When a rename is pending (rename on create is meaningless)
     * @return void
     */
    public function create(): void
    {
        if ($this->rename instanceof RenameCollection) {
            throw new RuntimeException(sprintf(
                'Cannot rename collection `%s` on create(): call update() to rename an existing collection.',
                $this->getName(),
            ));
        }

        $this->execute($this->buildCreateIntent());
        $this->reset();
    }

    /**
     * Resets all pending changes.
     *
     * @return void
     */
    public function reset(): void
    {
        $this->drop = false;
        $this->rename = null;
        $this->updating = false;
        $this->fields = [];
        $this->changedFields = [];
        $this->removedDefinitions = [];
        $this->removedFields = [];
        $this->fieldRenames = [];
        $this->indexes = [];
        $this->droppedIndexes = [];
        $this->validator = null;
    }

    /**
     * Throws for SQL-only table concepts with no Mongo analog.
     *
     * Ported SQL migrations referencing these fail loudly instead of
     * fatalling on an undefined method.
     *
     * @param string $method SQL-only method name
     * @param array<mixed> $args Ignored arguments
     * @throws \BadMethodCallException Always
     * @return never
     */
    protected function unsupported(string $method, array $args = []): never
    {
        unset($args);

        throw new BadMethodCallException(sprintf(
            '`%s` is not supported on Mongo. Use collections, fields, indexes, and `$jsonSchema` validators instead.',
            $method,
        ));
    }

    /**
     * @param mixed ...$args Ignored
     * @throws \BadMethodCallException Always
     * @return never
     */
    public function addForeignKey(mixed ...$args): never
    {
        $this->unsupported('addForeignKey', $args);
    }

    /**
     * @param mixed ...$args Ignored
     * @throws \BadMethodCallException Always
     * @return never
     */
    public function dropForeignKey(mixed ...$args): never
    {
        $this->unsupported('dropForeignKey', $args);
    }

    /**
     * @param mixed ...$args Ignored
     * @throws \BadMethodCallException Always
     * @return never
     */
    public function addCheckConstraint(mixed ...$args): never
    {
        $this->unsupported('addCheckConstraint', $args);
    }

    /**
     * @param mixed ...$args Ignored
     * @throws \BadMethodCallException Always
     * @return never
     */
    public function dropCheckConstraint(mixed ...$args): never
    {
        $this->unsupported('dropCheckConstraint', $args);
    }

    /**
     * @param mixed ...$args Ignored
     * @throws \BadMethodCallException Always
     * @return never
     */
    public function createTrigger(mixed ...$args): never
    {
        $this->unsupported('createTrigger', $args);
    }

    /**
     * @param mixed ...$args Ignored
     * @throws \BadMethodCallException Always
     * @return never
     */
    public function dropTrigger(mixed ...$args): never
    {
        $this->unsupported('dropTrigger', $args);
    }

    /**
     * @param mixed ...$args Ignored
     * @throws \BadMethodCallException Always
     * @return never
     */
    public function partitionBy(mixed ...$args): never
    {
        $this->unsupported('partitionBy', $args);
    }

    /**
     * Builds the intent for a create operation.
     *
     * @return \Crustum\Mongo\Migration\Db\Plan\Intent
     */
    protected function buildCreateIntent(): Intent
    {
        $intent = new Intent();

        if ($this->drop) {
            $snapshot = null;
            if ($this->getAdapter()->hasCollection($this->getName())) {
                $snapshot = [
                    'validator' => $this->getAdapter()->getValidator($this->getName()),
                    'indexes' => $this->getAdapter()->getIndexes($this->getName()),
                ];
            }
            $intent->addAction(new DropCollection($this->getName(), $snapshot));

            return $intent;
        }

        $intent->addAction(new CreateCollection($this->getName(), $this->options));

        foreach ($this->fields as $definition) {
            $intent->addAction(AddField::fromDefinition($this->getName(), $definition));
        }

        foreach ($this->changedFields as $definition) {
            $intent->addAction(AddField::fromDefinition($this->getName(), $definition));
        }

        $this->collectIndexAdds($intent);

        return $intent;
    }

    /**
     * Builds the intent for an update operation.
     *
     * Pre-merges declarations into the live validator and captures
     * pre-images, so `Plan::execute()` performs no reads.
     *
     * @return \Crustum\Mongo\Migration\Db\Plan\Intent
     */
    protected function buildUpdateIntent(): Intent
    {
        $intent = new Intent();

        if ($this->rename instanceof RenameCollection) {
            $intent->addAction($this->rename);
        }

        $adapter = $this->getAdapter();
        $liveValidator = $adapter->hasCollection($this->getName())
            ? $adapter->getValidator($this->getName())
            : null;
        $liveIndexes = $adapter->hasCollection($this->getName())
            ? $adapter->getIndexes($this->getName())
            : [];

        if ($this->validator !== null) {
            $intent->addAction(new SetValidator($this->getName(), $this->validator, $liveValidator, true));
        } elseif ($this->hasFieldChanges()) {
            $intent->addAction(new SetValidator(
                $this->getName(),
                $this->mergeValidator($liveValidator),
                $liveValidator,
                true,
            ));
        }

        foreach ($this->fields as $definition) {
            $intent->addAction(AddField::fromDefinition($this->getName(), $definition));
        }

        foreach ($this->changedFields as $definition) {
            $intent->addAction(ChangeField::fromDefinition($this->getName(), $definition));
        }

        foreach (array_keys($this->removedFields) as $name) {
            $intent->addAction(new RemoveField(
                $this->getName(),
                $name,
                $this->removedDefinitions[$name] ?? null,
            ));
        }

        foreach ($this->fieldRenames as $rename) {
            $intent->addAction(new RenameField($this->getName(), $rename['from'], $rename['to']));
        }

        $this->collectIndexAdds($intent);

        foreach (array_keys($this->droppedIndexes) as $indexName) {
            $captured = $liveIndexes[$indexName] ?? null;
            $intent->addAction(new DropIndex(
                $this->getName(),
                $indexName,
                is_array($captured) && isset($captured['key']) && is_array($captured['key'])
                    ? $captured['key']
                    : null,
                is_array($captured) ? array_diff_key($captured, ['key' => true]) : [],
            ));
        }

        return $intent;
    }

    /**
     * Whether any field-level change is pending.
     *
     * @return bool
     */
    protected function hasFieldChanges(): bool
    {
        return $this->fields !== []
            || $this->changedFields !== []
            || $this->removedFields !== []
            || $this->fieldRenames !== [];
    }

    /**
     * Merges pending field changes into the live validator.
     *
     * Starts from the live properties, applies removals, renames, then
     * additions/changes — mirroring the previous `Plan::validatorFor()`
     * merge, now at intent-build time.
     *
     * @param array<string, mixed>|null $liveValidator Live validator, if any
     * @return array<string, mixed>
     */
    protected function mergeValidator(?array $liveValidator): array
    {
        $properties = [];
        if (is_array($liveValidator) && isset($liveValidator['$jsonSchema']['properties']) && is_array($liveValidator['$jsonSchema']['properties'])) {
            $properties = $liveValidator['$jsonSchema']['properties'];
        }

        foreach (array_keys($this->removedFields) as $name) {
            unset($properties[$name]);
        }

        foreach ($this->fieldRenames as $rename) {
            if (isset($properties[$rename['from']])) {
                $properties[$rename['to']] = $properties[$rename['from']];
                unset($properties[$rename['from']]);
            }
        }

        foreach ($this->fields + $this->changedFields as $definition) {
            $properties[$definition->name] = $definition->toJsonSchemaProperty();
        }

        return [
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => $properties,
                'additionalProperties' => true,
            ],
        ];
    }

    /**
     * Collects AddIndex actions for the pending index definitions.
     *
     * @param \Crustum\Mongo\Migration\Db\Plan\Intent $intent The intent
     * @return void
     */
    protected function collectIndexAdds(Intent $intent): void
    {
        foreach ($this->indexes as $indexName => $index) {
            $intent->addAction(new AddIndex($this->getName(), $indexName, $index['key'], $index['options']));
        }
    }

    /**
     * Executes an intent through a resolved plan against the adapter.
     *
     * @param \Crustum\Mongo\Migration\Db\Plan\Intent $intent The intent
     * @return void
     */
    protected function execute(Intent $intent): void
    {
        (new Plan($intent))->execute($this->getAdapter());
    }

    /**
     * Computes the default index name MongoDB generates for a key map.
     *
     * @param array<string, int|string> $key The index key(s)
     * @return string The generated index name
     */
    protected function defaultIndexName(array $key): string
    {
        return IndexDefinition::defaultIndexName($key);
    }
}
