<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db\Action;

use Crustum\Mongo\Migration\Db\ViewDefinition;

/**
 * Drops a read-only MongoDB view.
 */
class DropView extends Action
{
    /**
     * Constructor.
     *
     * @param string $viewName View name
     * @param \Crustum\Mongo\Migration\Db\ViewDefinition|null $definition Captured definition for inversion
     */
    public function __construct(
        protected string $viewName,
        protected ?ViewDefinition $definition = null,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return 'dropView';
    }

    /**
     * @inheritDoc
     */
    public function getCollectionName(): string
    {
        return $this->viewName;
    }

    /**
     * Returns the view name.
     *
     * @return string
     */
    public function getViewName(): string
    {
        return $this->viewName;
    }

    /**
     * Returns the captured definition for inversion, if any.
     *
     * @return \Crustum\Mongo\Migration\Db\ViewDefinition|null
     */
    public function getView(): ?ViewDefinition
    {
        return $this->definition;
    }
}
