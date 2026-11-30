<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db\Action;

use Crustum\Mongo\Migration\Db\FieldDefinition;

/**
 * Removes a field from a collection's validator.
 */
class RemoveField extends Action
{
    /**
     * Constructor.
     *
     * @param string $collection Collection name
     * @param string $name Field name
     * @param \Crustum\Mongo\Migration\Db\FieldDefinition|null $removed Captured definition for inversion
     */
    public function __construct(
        protected string $collection,
        protected string $name,
        protected ?FieldDefinition $removed = null,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return 'removeField';
    }

    /**
     * Returns the collection name.
     *
     * @return string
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
     * Returns the captured definition for inversion, if any.
     *
     * @return \Crustum\Mongo\Migration\Db\FieldDefinition|null
     */
    public function getRemovedDefinition(): ?FieldDefinition
    {
        return $this->removed;
    }
}
