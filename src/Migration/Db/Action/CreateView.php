<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db\Action;

use Crustum\Mongo\Migration\Db\ViewDefinition;

/**
 * Creates a read-only MongoDB view.
 */
class CreateView extends Action
{
    /**
     * Constructor.
     *
     * @param \Crustum\Mongo\Migration\Db\ViewDefinition $definition View definition
     */
    public function __construct(
        protected ViewDefinition $definition,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return 'createView';
    }

    /**
     * @inheritDoc
     */
    public function getCollectionName(): string
    {
        return $this->definition->viewName;
    }

    /**
     * Returns the view definition.
     *
     * @return \Crustum\Mongo\Migration\Db\ViewDefinition
     */
    public function getView(): ViewDefinition
    {
        return $this->definition;
    }
}
