<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db\Action;

use Crustum\Mongo\Migration\Db\FieldDefinition;

/**
 * Changes the definition of an existing field.
 *
 * Executor folds into `setValidator` like `AddField`; the explicit node
 * fixes intent and enables true inversion via the captured previous type.
 */
class ChangeField extends Action
{
    /**
     * Constructor.
     *
     * @param string $collection Collection name
     * @param string $name Field name
     * @param string $type New canonical Mongo type
     * @param array<string, mixed> $options New field options
     * @param string|null $previousType Previous type, when known (for inversion)
     * @param array<string, mixed>|null $previousOptions Previous options, when known
     */
    public function __construct(
        protected string $collection,
        protected string $name,
        protected string $type,
        protected array $options = [],
        protected ?string $previousType = null,
        protected ?array $previousOptions = null,
    ) {
    }

    /**
     * Builds an action from a field definition.
     *
     * @param string $collection Collection name
     * @param \Crustum\Mongo\Migration\Db\FieldDefinition $definition New definition
     * @return self
     */
    public static function fromDefinition(string $collection, FieldDefinition $definition): self
    {
        return new self($collection, $definition->name, $definition->type, $definition->toOptions());
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return 'changeField';
    }

    /**
     * @inheritDoc
     */
    public function getCollectionName(): string
    {
        return $this->collection;
    }

    /**
     * Returns the field name.
     *
     * @return string
     */
    public function getFieldName(): string
    {
        return $this->name;
    }

    /**
     * Returns the new canonical Mongo type.
     *
     * @return string
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Returns the new field options.
     *
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * Returns the previous type, when captured.
     *
     * @return string|null
     */
    public function getPreviousType(): ?string
    {
        return $this->previousType;
    }

    /**
     * Returns the previous options, when captured.
     *
     * @return array<string, mixed>|null
     */
    public function getPreviousOptions(): ?array
    {
        return $this->previousOptions;
    }
}
