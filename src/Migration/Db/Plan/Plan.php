<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db\Plan;

use Crustum\Mongo\Migration\Db\Action\AddField;
use Crustum\Mongo\Migration\Db\Action\AddIndex;
use Crustum\Mongo\Migration\Db\Action\ChangeField;
use Crustum\Mongo\Migration\Db\Action\CreateCollection;
use Crustum\Mongo\Migration\Db\Action\CreateView;
use Crustum\Mongo\Migration\Db\Action\DropCollection;
use Crustum\Mongo\Migration\Db\Action\DropIndex;
use Crustum\Mongo\Migration\Db\Action\DropView;
use Crustum\Mongo\Migration\Db\Action\RemoveField;
use Crustum\Mongo\Migration\Db\Action\RenameCollection;
use Crustum\Mongo\Migration\Db\Action\RenameField;
use Crustum\Mongo\Migration\Db\Action\SetValidator;
use Crustum\Mongo\Migration\Db\Adapter\AdapterInterface;
use Crustum\Mongo\Migration\Db\FieldDefinition;
use Crustum\Mongo\Migration\Db\ViewDefinition;
use Crustum\Mongo\Migration\Migration\IrreversibleMigrationException;

/**
 * Turns an Intent into an ordered, conflict-free sequence of adapter calls.
 *
 * Ported and reduced from cakephp/migrations `Db\Plan\Plan`: instead of SQL
 * dialect statements, actions are executed through the Mongo adapter. Mongo has
 * no "add column" DDL: fields are `$jsonSchema` validator properties, so field
 * actions are folded into a `setValidator` call. Unlike the SQL plan, this
 * plan is pure: `execute()` performs no reads — `Collection` captures
 * pre-images at intent-build time and `validatorFor()` folds declared
 * definitions only.
 *
 * Execution order: creates -> renames -> per-collection alters
 * (validator, data field renames, index drops, index creates) -> drops.
 *
 * @rewritten-from \Migrations\Db\Plan\Plan
 */
class Plan
{
    /**
     * CreateCollection actions keyed by collection.
     *
     * @var array<string, \Crustum\Mongo\Migration\Db\Action\CreateCollection>
     */
    protected array $creates = [];

    /**
     * Per-collection alters in first-seen order.
     *
     * @var array<string, \Crustum\Mongo\Migration\Db\Plan\CollectionAlter>
     */
    protected array $alters = [];

    /**
     * RenameCollection actions.
     *
     * @var list<\Crustum\Mongo\Migration\Db\Action\RenameCollection>
     */
    protected array $renames = [];

    /**
     * DropCollection actions.
     *
     * @var list<\Crustum\Mongo\Migration\Db\Action\DropCollection>
     */
    protected array $drops = [];

    /**
     * View actions in declaration order.
     *
     * @var list<\Crustum\Mongo\Migration\Db\Action\CreateView|\Crustum\Mongo\Migration\Db\Action\DropView>
     */
    protected array $views = [];

    /**
     * Constructor.
     *
     * @param \Crustum\Mongo\Migration\Db\Plan\Intent $intent All the actions to execute
     */
    public function __construct(Intent $intent)
    {
        $this->gather($intent->getActions());
        $this->resolveConflicts();
    }

    /**
     * Executes this plan using the given adapter.
     *
     * Performs no reads: validators were pre-merged at intent-build time.
     *
     * @param \Crustum\Mongo\Migration\Db\Adapter\AdapterInterface $executor The adapter
     * @return void
     */
    public function execute(AdapterInterface $executor): void
    {
        foreach ($this->creates as $collection => $action) {
            $options = $action->getOptions();
            $validator = $this->validatorFor(
                $this->alters[$collection] ?? null,
                $options['validator'] ?? null,
            );
            if ($validator !== null) {
                $options['validator'] = $validator;
            }

            $executor->createCollection($collection, $options);
        }

        foreach ($this->renames as $action) {
            $executor->renameCollection($action->getFrom(), $action->getTo(), $action->getDropTarget());
        }

        foreach ($this->alters as $collection => $alter) {
            $isCreate = isset($this->creates[$collection]);
            if (!$isCreate) {
                $validator = $this->validatorFor($alter, null);
                if ($validator !== null) {
                    $executor->setValidator($collection, $validator);
                }

                foreach ($alter->getFieldRenames() as $rename) {
                    $executor->renameField($collection, $rename->getFrom(), $rename->getTo());
                }
            }

            foreach ($alter->getIndexDrops() as $action) {
                $executor->dropIndex($action->getCollectionName(), $action->getIndexName());
            }

            foreach ($alter->getIndexCreates() as $action) {
                $options = $action->getOptions();
                $options['name'] = $action->getIndexName();
                $executor->createIndex($action->getCollectionName(), $action->getKey(), $options);
            }
        }

        foreach ($this->views as $action) {
            if ($action instanceof CreateView) {
                $view = $action->getView();
                $executor->createView($view->viewName, $view->viewOn, $view->pipeline, $view->options);
            } else {
                $executor->dropView($action->getViewName());
            }
        }

        foreach ($this->drops as $action) {
            $executor->dropCollection($action->getCollectionName());
        }
    }

    /**
     * Executes the inverse plan (rollback) using the given adapter.
     *
     * Replays captured pre-images only: drops recreate the snapshot,
     * validators restore the previous value, index drops recreate the
     * captured key and options. Anything without a pre-image throws
     * `IrreversibleMigrationException` instead of fabricating data.
     *
     * @param \Crustum\Mongo\Migration\Db\Adapter\AdapterInterface $executor The adapter
     * @throws \Crustum\Mongo\Migration\Migration\IrreversibleMigrationException
     * @return void
     */
    public function executeInverse(AdapterInterface $executor): void
    {
        foreach (array_reverse($this->drops) as $action) {
            $snapshot = $action->getSnapshot();
            $executor->createCollection($action->getCollectionName());
            if (is_array($snapshot)) {
                if (isset($snapshot['validator'])) {
                    $executor->setValidator($action->getCollectionName(), $snapshot['validator']);
                }
                foreach ($snapshot['indexes'] ?? [] as $indexName => $index) {
                    if (!is_array($index) || !isset($index['key'])) {
                        continue;
                    }
                    $options = $index;
                    unset($options['key']);
                    $options['name'] = (string)$indexName;
                    $executor->createIndex($action->getCollectionName(), $index['key'], $options);
                }
            }
        }

        foreach (array_reverse($this->renames) as $action) {
            $executor->renameCollection($action->getTo(), $action->getFrom(), $action->getDropTarget());
        }

        foreach (array_reverse($this->views) as $action) {
            if ($action instanceof DropView) {
                $definition = $action->getView();
                if (!$definition instanceof ViewDefinition) {
                    throw new IrreversibleMigrationException(sprintf(
                        'Cannot reverse dropping view "%s": no definition was captured.',
                        $action->getViewName(),
                    ));
                }
                $executor->createView(
                    $definition->viewName,
                    $definition->viewOn,
                    $definition->pipeline,
                    $definition->options,
                );
            } else {
                $executor->dropView($action->getView()->viewName);
            }
        }

        foreach (array_reverse($this->alters) as $collection => $alter) {
            $isCreate = isset($this->creates[$collection]);

            foreach (array_reverse($alter->getIndexCreates()) as $action) {
                $executor->dropIndex($action->getCollectionName(), $action->getIndexName());
            }

            foreach (array_reverse($alter->getIndexDrops()) as $action) {
                $key = $action->getKey();
                if ($key === null) {
                    throw new IrreversibleMigrationException(sprintf(
                        'Cannot reverse dropping index "%s" on collection "%s": no key was captured.',
                        $action->getIndexName(),
                        $action->getCollectionName(),
                    ));
                }
                $options = $action->getOptions();
                $options['name'] = $action->getIndexName();
                $executor->createIndex($action->getCollectionName(), $key, $options);
            }

            if ($isCreate) {
                continue;
            }

            foreach (array_reverse($alter->getFieldRenames()) as $rename) {
                $executor->renameField($collection, $rename->getTo(), $rename->getFrom());
            }

            $explicit = $alter->getValidator();
            if ($explicit !== null) {
                if (!$explicit->hasPreviousValidator()) {
                    throw new IrreversibleMigrationException(sprintf(
                        'Cannot reverse the validator of collection "%s": no pre-image was captured.',
                        $collection,
                    ));
                }
                $executor->setValidator($collection, $explicit->getPreviousValidator());
            } elseif ($alter->hasValidatorChanges()) {
                throw new IrreversibleMigrationException(sprintf(
                    'Cannot reverse the field changes of collection "%s": no validator pre-image was captured.',
                    $collection,
                ));
            }
        }

        foreach (array_reverse($this->creates) as $action) {
            $executor->dropCollection($action->getCollectionName());
        }
    }

    /**
     * Builds the validator to apply for a collection alter.
     *
     * An explicit SetValidator wins; otherwise declared fields are folded
     * into a fresh property map. Performs no reads: the live merge happens
     * at intent-build time in `Collection`.
     *
     * @param \Crustum\Mongo\Migration\Db\Plan\CollectionAlter|null $alter The alter, if any
     * @param array<string, mixed>|null $optionValidator Validator passed as a create option
     * @return array<string, mixed>|null
     */
    protected function validatorFor(?CollectionAlter $alter, ?array $optionValidator): ?array
    {
        if ($optionValidator !== null) {
            return $optionValidator;
        }

        if (!$alter instanceof CollectionAlter) {
            return null;
        }

        if ($alter->getValidator() instanceof SetValidator) {
            return $alter->getValidator()->getValidator();
        }

        if (!$alter->hasValidatorChanges()) {
            return null;
        }

        $removed = [];
        foreach (array_keys($alter->getFieldRemoves()) as $name) {
            $removed[$name] = true;
        }

        $properties = [];
        foreach ($alter->getFields() as $field) {
            $bsonType = FieldDefinition::bsonType($field->getType());
            $options = $field->getOptions();
            if (($options['null'] ?? false) === true) {
                $bsonType = [$bsonType, 'null'];
            }

            $definition = ['bsonType' => $bsonType];

            foreach (['items', 'properties', 'enum'] as $key) {
                if (isset($options[$key]) && is_array($options[$key])) {
                    $definition[$key] = $options[$key];
                }
            }

            $properties[$field->getFieldName()] = $definition;
            unset($removed[$field->getFieldName()]);
        }

        foreach (array_keys($removed) as $name) {
            unset($properties[$name]);
        }

        foreach ($alter->getFieldRenames() as $rename) {
            if (isset($properties[$rename->getFrom()])) {
                $properties[$rename->getTo()] = $properties[$rename->getFrom()];
                unset($properties[$rename->getFrom()]);
            }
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
     * Returns the alter for a collection, creating it on first use.
     *
     * @param string $collection Collection name
     * @return \Crustum\Mongo\Migration\Db\Plan\CollectionAlter
     */
    protected function alter(string $collection): CollectionAlter
    {
        $this->alters[$collection] ??= new CollectionAlter($collection);

        return $this->alters[$collection];
    }

    /**
     * Buckets the intent actions into the plan's steps.
     *
     * @param list<\Crustum\Mongo\Migration\Db\Action\Action> $actions The actions
     * @return void
     */
    protected function gather(array $actions): void
    {
        foreach ($actions as $action) {
            if ($action instanceof CreateCollection) {
                $this->creates[$action->getCollectionName()] = $action;
            } elseif ($action instanceof SetValidator) {
                $this->alter($action->getCollectionName())->setValidator($action);
            } elseif ($action instanceof AddField || $action instanceof ChangeField) {
                $this->alter($action->getCollectionName())->addField($action);
            } elseif ($action instanceof RemoveField) {
                $this->alter($action->getCollectionName())->addFieldRemove($action);
            } elseif ($action instanceof RenameField) {
                $this->alter($action->getCollectionName())->addFieldRename($action);
            } elseif ($action instanceof AddIndex) {
                $this->alter($action->getCollectionName())->addIndexCreate($action);
            } elseif ($action instanceof DropIndex) {
                $this->alter($action->getCollectionName())->addIndexDrop($action);
            } elseif ($action instanceof RenameCollection) {
                $this->renames[] = $action;
            } elseif ($action instanceof CreateView || $action instanceof DropView) {
                $this->views[] = $action;
            } elseif ($action instanceof DropCollection) {
                $this->drops[] = $action;
            }
        }
    }

    /**
     * Removes conflicting or redundant actions.
     *
     * A drop wins over every other action for the same collection. An index
     * create/drop pair for the same name cancels only when it is provably a
     * no-op: a legacy drop without a captured payload, or identical key and
     * index flags on both sides. A drop+recreate with different options stays
     * and executes as drop-then-create.
     *
     * @return void
     */
    protected function resolveConflicts(): void
    {
        foreach ($this->drops as $drop) {
            $name = $drop->getCollectionName();
            unset($this->creates[$name], $this->alters[$name]);
        }

        foreach ($this->alters as $alter) {
            foreach ($alter->getIndexCreates() as $indexName => $create) {
                $drops = $alter->getIndexDrops();
                if (!isset($drops[$indexName])) {
                    continue;
                }
                $drop = $drops[$indexName];
                if ($drop->getKey() === null || self::indexSignaturesEqual($create, $drop)) {
                    $alter->removeIndexCreate($indexName);
                    $alter->removeIndexDrop($indexName);
                }
            }
        }
    }

    /**
     * Compares an index creation with a captured drop for no-op equality.
     *
     * @param \Crustum\Mongo\Migration\Db\Action\AddIndex $create The creation
     * @param \Crustum\Mongo\Migration\Db\Action\DropIndex $drop The drop
     * @return bool
     */
    protected static function indexSignaturesEqual(AddIndex $create, DropIndex $drop): bool
    {
        if ($drop->getKey() !== $create->getKey()) {
            return false;
        }

        foreach (['unique', 'sparse'] as $flag) {
            if ((bool)($create->getOptions()[$flag] ?? false) !== (bool)($drop->getOptions()[$flag] ?? false)) {
                return false;
            }
        }

        return true;
    }
}
