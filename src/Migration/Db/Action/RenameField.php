<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db\Action;

/**
 * Renames a field, preserving its definition and (via the adapter) its data.
 *
 * Executor renames the `$jsonSchema` property and issues a data `$rename`;
 * it is not equivalent to an `AddField` + `RemoveField` pair.
 */
class RenameField extends Action
{
    /**
     * Constructor.
     *
     * @param string $collection Collection name
     * @param string $from Current field name
     * @param string $to New field name
     */
    public function __construct(
        protected string $collection,
        protected string $from,
        protected string $to,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return 'renameField';
    }

    /**
     * @inheritDoc
     */
    public function getCollectionName(): string
    {
        return $this->collection;
    }

    /**
     * Returns the current field name.
     *
     * @return string
     */
    public function getFrom(): string
    {
        return $this->from;
    }

    /**
     * Returns the new field name.
     *
     * @return string
     */
    public function getTo(): string
    {
        return $this->to;
    }
}
