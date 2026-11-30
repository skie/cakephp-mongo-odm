# Writing Migrations

Migrations are a declarative API that helps you transform your database. Each
migration is a PHP class extending `Crustum\Mongo\Migration\BaseMigration`.
Prefer `change()` for reversible schema work; use `up()`/`down()` when an
operation has no invertible pre-image.

For generating migration files with `bake`, naming patterns, and command-line
column syntax, see [Creating
Migrations](../getting-started/creating-migrations).

## The Change Method

In `change()`, Migrations records your builder calls as value objects and
figures out the rollback operations from captured pre-images. For example:

```php
<?php
declare(strict_types=1);

use Crustum\Mongo\Migration\BaseMigration;

class CreateUserLogins extends BaseMigration
{
    public function change(): void
    {
        // create the collection
        $collection = $this->collection('user_logins');
        $collection->addColumn('user_id', 'objectid')
            ->addColumn('created', 'date')
            ->create();
    }
}
```

When executed, this migration creates the `user_logins` collection on the way
up and drops it on the way down. When a `change()` method exists, Migrations
ignores `up()` and `down()` — if you need those, write a separate migration.

> [!NOTE]
> When creating or updating collections inside `change()`, use the `create()`
> and `update()` terminators. Migrations cannot determine from `save()` alone
> whether you are creating a new collection or modifying an existing one.

The following actions are reversible through the `Collection` API and are
automatically reversed:

- Creating a collection
- Renaming a collection (`rename()` swaps back on rollback)
- Adding a field (`removeField` on the way down)
- Changing a field (restores the previous definition)
- Renaming a field (swaps back on rollback)
- Adding an index / dropping an index (full key + options both ways)
- Setting a validator (restores the previous validator)
- Creating / dropping a view

If an operation cannot be reversed, rollback throws
`IrreversibleMigrationException`. If you need an irreversible step inside
`change()`, guard it with `$this->isMigratingUp()`:

```php
public function change(): void
{
    $collection = $this->collection('user_logins');
    $collection->addColumn('user_id', 'objectid')
        ->addColumn('created', 'date')
        ->create();

    if ($this->isMigratingUp()) {
        // data backfill or another irreversible step
    }
}
```

## The Up and Down Methods

The `up()` method runs when migrating up and the migration has not been
executed yet. The `down()` method runs when migrating down and the migration
has been executed in the past. Use them for transformations whose rollback you
describe by hand — for example removing a pre-existing field:

```php
public function up(): void
{
    $collection = $this->collection('users');
    $collection->removeField('legacy_token');
    $collection->update();
}

public function down(): void
{
    $collection = $this->collection('users');
    $collection->addColumn('legacy_token', 'string', ['null' => true]);
    $collection->update();
}
```

## Working With Collections

The `Collection` object (`Crustum\Mongo\Migration\Db\Collection`) is the unit
of DDL. Retrieve one with `$this->collection('name')` from a migration, or via
`$this->collection()`, `createCollection()`, `dropCollection()`,
`renameCollection()`, `index()`, `uniqueIndex()`, `dropIndex()`, and
`setValidator()` helpers on `BaseMigration`.

Schema methods:

- `addField()` / `addColumn()` (alias), `changeField()`, `removeField()`,
  `renameField()`
- `getField()` / `getFields()` / `hasField()` introspection
- `addIndex($key, $options)`, `removeIndex($name)`, `hasIndex($name)` — index
  keys are Mongo key maps (`['email' => 1]`), options carry `unique`,
  `sparse`, `expireAfterSeconds`, `partialFilterExpression`, `name`
- `setValidator($validator)` — the only validator write path; `null` clears.
  `hasValidator()` / `getValidator()` read the live validator
- `createView($name, $viewOn, $pipeline)` / `dropView($name)` for read-only
  views
- `create()` / `update()` / `save()` terminators, `exists()`,
  `truncate()` (empties while preserving indexes)

All declarations are pre-merged into the live validator and pre-images are
captured at record time, so `Plan::execute()` performs no schema reads.
Execution order is fixed: creates → renames → alters (validator, data field
renames, index drops, index creates) → views → drops.

The following SQL-only methods exist purely to fail loudly with
`BadMethodCallException('not supported on Mongo')` instead of a confusing
undefined-method error: `addForeignKey`, `dropForeignKey`,
`addCheckConstraint`, `dropCheckConstraint`, `createTrigger`, `dropTrigger`,
`partitionBy`. Model constraints with `$jsonSchema` validators or ODM rules
instead.

`update()` on a nonexistent collection throws with a clear message. After
`change()`/`up()`, `postFlightCheck()` throws when the builder still holds
pending actions — a terminator call is required.

## Reversible and Directional Migrations

Two marker interfaces restore `use` compatibility with copied migration
templates and document the `change`-vs-`up/down` contract:

- `Crustum\Mongo\Migration\ReversibleMigrationInterface` (`change()` inverts
  automatically)
- `Crustum\Mongo\Migration\DirectionalMigrationInterface` (`up()`/`down()`
  run by direction)

The runtime dispatches on both markers with a `method_exists()` fallback.

## Should Execute

`shouldExecute()` runs before the migration executes and can skip it. It
returns `true` by default; override it in your migration. The adapter is
available inside, so the decision can depend on live state:

```php
public function shouldExecute(): bool
{
    return !$this->hasCollection('legacy_import');
}
```

## Schema Introspection

`BaseMigration` exposes `hasCollection()` and `listCollections()`; the
`Collection` builder adds `hasField()`, `getField()`, `getFields()`,
`hasIndex()`, `hasValidator()`, and `getValidator()`. Introspection reads the
live schema when the migration runs.
