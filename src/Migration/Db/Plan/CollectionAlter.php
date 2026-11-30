<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db\Plan;

use Crustum\Mongo\Migration\Db\Action\AddField;
use Crustum\Mongo\Migration\Db\Action\AddIndex;
use Crustum\Mongo\Migration\Db\Action\ChangeField;
use Crustum\Mongo\Migration\Db\Action\DropIndex;
use Crustum\Mongo\Migration\Db\Action\RemoveField;
use Crustum\Mongo\Migration\Db\Action\RenameField;
use Crustum\Mongo\Migration\Db\Action\SetValidator;

/**
 * Per-collection grouping of alter actions within a plan.
 *
 * Mongo analog of `Migrations\Db\Plan\AlterTable`: one node per collection
 * per plan replaces the string-keyed bucket arrays as the primary structure.
 * Drops and renames stay plan-level lists (see `Plan`).
 */
class CollectionAlter
{
    /**
     * Constructor.
     *
     * @param string $collection Collection name
     */
    public function __construct(
        protected string $collection,
    ) {
    }

    /**
     * Field additions/changes keyed by field name (last wins).
     *
     * @var array<string, \Crustum\Mongo\Migration\Db\Action\AddField|\Crustum\Mongo\Migration\Db\Action\ChangeField>
     */
    protected array $fields = [];

    /**
     * Field removals keyed by field name.
     *
     * @var array<string, \Crustum\Mongo\Migration\Db\Action\RemoveField>
     */
    protected array $fieldRemoves = [];

    /**
     * Field renames in declaration order.
     *
     * @var list<\Crustum\Mongo\Migration\Db\Action\RenameField>
     */
    protected array $fieldRenames = [];

    /**
     * Explicit validator action, when set.
     *
     * @var \Crustum\Mongo\Migration\Db\Action\SetValidator|null
     */
    protected ?SetValidator $validator = null;

    /**
     * Index creations keyed by index name.
     *
     * @var array<string, \Crustum\Mongo\Migration\Db\Action\AddIndex>
     */
    protected array $indexCreates = [];

    /**
     * Index drops keyed by index name.
     *
     * @var array<string, \Crustum\Mongo\Migration\Db\Action\DropIndex>
     */
    protected array $indexDrops = [];

    /**
     * Returns the collection name.
     *
     * @return string
     */
    public function getCollection(): string
    {
        return $this->collection;
    }

    /**
     * Adds a field declaration (add or change, last wins per name).
     *
     * @param \Crustum\Mongo\Migration\Db\Action\AddField|\Crustum\Mongo\Migration\Db\Action\ChangeField $action The action
     * @return void
     */
    public function addField(AddField|ChangeField $action): void
    {
        $this->fields[$action->getFieldName()] = $action;
    }

    /**
     * Adds a field removal.
     *
     * @param \Crustum\Mongo\Migration\Db\Action\RemoveField $action The action
     * @return void
     */
    public function addFieldRemove(RemoveField $action): void
    {
        $this->fieldRemoves[$action->getFieldName()] = $action;
    }

    /**
     * Adds a field rename.
     *
     * @param \Crustum\Mongo\Migration\Db\Action\RenameField $action The action
     * @return void
     */
    public function addFieldRename(RenameField $action): void
    {
        $this->fieldRenames[] = $action;
    }

    /**
     * Sets the explicit validator action.
     *
     * @param \Crustum\Mongo\Migration\Db\Action\SetValidator $action The action
     * @return void
     */
    public function setValidator(SetValidator $action): void
    {
        $this->validator = $action;
    }

    /**
     * Adds an index creation.
     *
     * @param \Crustum\Mongo\Migration\Db\Action\AddIndex $action The action
     * @return void
     */
    public function addIndexCreate(AddIndex $action): void
    {
        $this->indexCreates[$action->getIndexName()] = $action;
    }

    /**
     * Adds an index drop.
     *
     * @param \Crustum\Mongo\Migration\Db\Action\DropIndex $action The action
     * @return void
     */
    public function addIndexDrop(DropIndex $action): void
    {
        $this->indexDrops[$action->getIndexName()] = $action;
    }

    /**
     * Returns the field declarations.
     *
     * @return array<string, \Crustum\Mongo\Migration\Db\Action\AddField|\Crustum\Mongo\Migration\Db\Action\ChangeField>
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    /**
     * Returns the field removals.
     *
     * @return array<string, \Crustum\Mongo\Migration\Db\Action\RemoveField>
     */
    public function getFieldRemoves(): array
    {
        return $this->fieldRemoves;
    }

    /**
     * Returns the field renames.
     *
     * @return list<\Crustum\Mongo\Migration\Db\Action\RenameField>
     */
    public function getFieldRenames(): array
    {
        return $this->fieldRenames;
    }

    /**
     * Returns the explicit validator action, if any.
     *
     * @return \Crustum\Mongo\Migration\Db\Action\SetValidator|null
     */
    public function getValidator(): ?SetValidator
    {
        return $this->validator;
    }

    /**
     * Returns the index creations.
     *
     * @return array<string, \Crustum\Mongo\Migration\Db\Action\AddIndex>
     */
    public function getIndexCreates(): array
    {
        return $this->indexCreates;
    }

    /**
     * Returns the index drops.
     *
     * @return array<string, \Crustum\Mongo\Migration\Db\Action\DropIndex>
     */
    public function getIndexDrops(): array
    {
        return $this->indexDrops;
    }

    /**
     * Removes an index creation, returning it when present.
     *
     * @param string $indexName Index name
     * @return \Crustum\Mongo\Migration\Db\Action\AddIndex|null
     */
    public function removeIndexCreate(string $indexName): ?AddIndex
    {
        if (!isset($this->indexCreates[$indexName])) {
            return null;
        }

        $action = $this->indexCreates[$indexName];
        unset($this->indexCreates[$indexName]);

        return $action;
    }

    /**
     * Removes an index drop, returning it when present.
     *
     * @param string $indexName Index name
     * @return \Crustum\Mongo\Migration\Db\Action\DropIndex|null
     */
    public function removeIndexDrop(string $indexName): ?DropIndex
    {
        if (!isset($this->indexDrops[$indexName])) {
            return null;
        }

        $action = $this->indexDrops[$indexName];
        unset($this->indexDrops[$indexName]);

        return $action;
    }

    /**
     * Whether this alter carries any validator-affecting change.
     *
     * @return bool
     */
    public function hasValidatorChanges(): bool
    {
        return $this->validator instanceof SetValidator
            || $this->fields !== []
            || $this->fieldRemoves !== []
            || $this->fieldRenames !== [];
    }
}
