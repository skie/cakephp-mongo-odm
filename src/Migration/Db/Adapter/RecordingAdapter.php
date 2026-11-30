<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db\Adapter;

use Crustum\Mongo\Migration\Db\Action\Action;
use Crustum\Mongo\Migration\Db\Action\AddIndex;
use Crustum\Mongo\Migration\Db\Action\CreateCollection;
use Crustum\Mongo\Migration\Db\Action\CreateView;
use Crustum\Mongo\Migration\Db\Action\DropCollection;
use Crustum\Mongo\Migration\Db\Action\DropIndex;
use Crustum\Mongo\Migration\Db\Action\DropView;
use Crustum\Mongo\Migration\Db\Action\RenameCollection;
use Crustum\Mongo\Migration\Db\Action\RenameField;
use Crustum\Mongo\Migration\Db\Action\SetValidator;
use Crustum\Mongo\Migration\Db\IndexDefinition;
use Crustum\Mongo\Migration\Db\Plan\Intent;
use Crustum\Mongo\Migration\Db\Plan\Plan;
use Crustum\Mongo\Migration\Db\ViewDefinition;
use Crustum\Mongo\Migration\Migration\IrreversibleMigrationException;
use Override;

/**
 * Recording proxy adapter.
 *
 * Records DDL as `Action` objects (never executing them) so `change()`
 * migrations can be reversed for the `down` direction. Pre-images are
 * captured at record time from the wrapped adapter; anything without a
 * pre-image throws `IrreversibleMigrationException` instead of being
 * fabricated. `executeInvertedCommands()` replays the plan inverse.
 *
 * @inspired-by \Migrations\Db\Adapter\RecordingAdapter
 */
class RecordingAdapter extends AdapterWrapper
{
    /**
     * Recorded forward actions.
     *
     * @var list<\Crustum\Mongo\Migration\Db\Action\Action>
     */
    protected array $commands = [];

    /**
     * @inheritDoc
     */
    #[Override]
    public function createCollection(string $name, array $options = []): void
    {
        $this->commands[] = new CreateCollection($name, $options);
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function dropCollection(string $name): void
    {
        $snapshot = null;
        if ($this->getAdapter()->hasCollection($name)) {
            $snapshot = [
                'validator' => $this->getAdapter()->getValidator($name),
                'indexes' => $this->getAdapter()->getIndexes($name),
            ];
        }
        $this->commands[] = new DropCollection($name, $snapshot);
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function renameCollection(string $from, string $to, bool $dropTarget = false): void
    {
        $this->commands[] = new RenameCollection($from, $to, $dropTarget);
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function createIndex(string $name, array|string $key, array $options = []): string
    {
        $definition = IndexDefinition::fromSpec($name, $key, $options);
        $this->commands[] = AddIndex::fromDefinition($definition);

        return $definition->name;
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function dropIndex(string $name, string $indexName): void
    {
        $captured = $this->getAdapter()->getIndexes($name)[$indexName] ?? null;
        $this->commands[] = new DropIndex(
            $name,
            $indexName,
            is_array($captured) && isset($captured['key']) && is_array($captured['key'])
                ? $captured['key']
                : null,
            is_array($captured) ? array_diff_key($captured, ['key' => true]) : [],
        );
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function setValidator(
        string $name,
        ?array $validator,
        ?string $validationLevel = null,
        ?string $validationAction = null,
    ): void {
        $previous = $this->getAdapter()->getValidator($name);
        $this->commands[] = new SetValidator($name, $validator, $previous, true);
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function renameField(string $collection, string $from, string $to): void
    {
        $this->commands[] = new RenameField($collection, $from, $to);
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function createView(string $viewName, string $viewOn, array $pipeline, array $options = []): void
    {
        $this->commands[] = new CreateView(new ViewDefinition($viewName, $viewOn, $pipeline, $options));
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function dropView(string $viewName): void
    {
        $this->commands[] = new DropView($viewName);
    }

    /**
     * Returns the recorded forward actions.
     *
     * @return list<\Crustum\Mongo\Migration\Db\Action\Action>
     */
    public function getCommands(): array
    {
        return $this->commands;
    }

    /**
     * Gets the recorded commands in reverse as an inspectable intent.
     *
     * Enables dry-run previews and unit tests without live calls. Anything
     * without a captured pre-image throws `IrreversibleMigrationException`.
     *
     * @throws \Crustum\Mongo\Migration\Migration\IrreversibleMigrationException
     * @return \Crustum\Mongo\Migration\Db\Plan\Intent
     */
    public function getInvertedCommands(): Intent
    {
        $inverted = new Intent();

        foreach (array_reverse($this->commands) as $command) {
            foreach ($this->invert($command) as $inverse) {
                $inverted->addAction($inverse);
            }
        }

        return $inverted;
    }

    /**
     * Executes the recorded commands in reverse.
     *
     * Single inversion path: the inspectable inverted intent runs forward
     * through `Plan::execute()`. Anything without a captured pre-image throws
     * `IrreversibleMigrationException` from `getInvertedCommands()`.
     *
     * @throws \Crustum\Mongo\Migration\Migration\IrreversibleMigrationException
     * @return void
     */
    public function executeInvertedCommands(): void
    {
        (new Plan($this->getInvertedCommands()))->execute($this->getAdapter());
    }

    /**
     * Maps a recorded action to its inverse actions.
     *
     * @param \Crustum\Mongo\Migration\Db\Action\Action $command Recorded action
     * @throws \Crustum\Mongo\Migration\Migration\IrreversibleMigrationException
     * @return list<\Crustum\Mongo\Migration\Db\Action\Action> The inverse actions
     */
    protected function invert(Action $command): array
    {
        if ($command instanceof CreateCollection) {
            return [new DropCollection($command->getCollectionName())];
        }

        if ($command instanceof DropCollection) {
            $snapshot = $command->getSnapshot();
            if ($snapshot === null) {
                throw new IrreversibleMigrationException(sprintf(
                    'Cannot reverse a "%s" command',
                    $command::class,
                ));
            }

            $validator = $snapshot['validator'] ?? null;
            $inverses = [new CreateCollection($command->getCollectionName())];
            if (is_array($validator)) {
                $inverses[] = new SetValidator($command->getCollectionName(), $validator);
            }
            $indexes = $snapshot['indexes'] ?? [];
            if (is_array($indexes)) {
                foreach ($indexes as $indexName => $index) {
                    if (!is_array($index) || !isset($index['key']) || !is_array($index['key'])) {
                        continue;
                    }
                    $options = $index;
                    unset($options['key']);
                    $inverses[] = new AddIndex($command->getCollectionName(), (string)$indexName, $index['key'], $options);
                }
            }

            return $inverses;
        }

        if ($command instanceof RenameCollection) {
            return [new RenameCollection($command->getTo(), $command->getFrom(), $command->getDropTarget())];
        }

        if ($command instanceof AddIndex) {
            return [new DropIndex($command->getCollectionName(), $command->getIndexName())];
        }

        if ($command instanceof DropIndex) {
            if ($command->getKey() === null) {
                throw new IrreversibleMigrationException(sprintf(
                    'Cannot reverse a "%s" command',
                    $command::class,
                ));
            }

            return [new AddIndex(
                $command->getCollectionName(),
                $command->getIndexName(),
                $command->getKey(),
                $command->getOptions(),
            )];
        }

        if ($command instanceof SetValidator) {
            if (!$command->hasPreviousValidator()) {
                throw new IrreversibleMigrationException(sprintf(
                    'Cannot reverse a "%s" command',
                    $command::class,
                ));
            }

            return [new SetValidator($command->getCollectionName(), $command->getPreviousValidator())];
        }

        if ($command instanceof RenameField) {
            return [new RenameField($command->getCollectionName(), $command->getTo(), $command->getFrom())];
        }

        if ($command instanceof CreateView) {
            return [new DropView($command->getView()->viewName)];
        }

        throw new IrreversibleMigrationException(sprintf(
            'Cannot reverse a "%s" command',
            $command::class,
        ));
    }
}
