# Integration and Deployment

This guide covers test integration, plugin usage, programmatic execution, and
deployment-related operational concerns.

## Using Migrations for Tests

If you are using migrations for your application schema, you can reuse them to
build schema in tests. In your application's `tests/bootstrap.php`, use the
`Migrator` class (`Crustum\Mongo\Migration\TestSuite\Migrator`):

```php
// in tests/bootstrap.php
use Crustum\Mongo\Migration\TestSuite\Migrator;

$migrator = new Migrator();

// Simple setup with no plugins
$migrator->run();

// Run a non-default connection
$migrator->run(['connection' => 'test_other']);

// Run migrations for plugins
$migrator->run(['plugin' => 'Contacts']);

// Run the Documents migrations on the test_docs connection
$migrator->run(['plugin' => 'Documents', 'connection' => 'test_docs']);
```

To run multiple sets of migrations, use `runMany()`:

```php
$migrator->runMany([
    ['plugin' => 'Contacts'],
    ['plugin' => 'Documents', 'connection' => 'test_docs'],
]);
```

The `Migrator` reuses existing schema when it is current; when the migration
history in the database differs from the filesystem, collections are dropped
and migrations rerun from the beginning. `truncate()` preserves indexes
(`deleteMany([])`); `dropCollections()` drops everything except the journal
collections (`cake_migrations`, `_seeds`).

Sibling awareness keeps multi-set runs on one connection safe: sets sharing a
`connection` are grouped, their migration ids are unioned, and only collections
outside the journal survive the `skip` filter.

If your database also contains collections not managed by your application,
exclude them from drop and truncate behavior with the `skip` option:

```php
$migrator->run(['connection' => 'test', 'skip' => ['audit_*']]);
```

The `skip` option accepts an `fnmatch()` compatible pattern. A hint is raised
when `skip` would hide collections owned by the migration journal of another
set on the same connection.

## Using Migrations in Plugins

Plugins can provide migration files in `config/MongoMigrations/` (and seeds in
`config/MongoSeeds/`). All commands scope execution with `--plugin` / `-p`:

```bash
bin/cake mongo migrations status -p PluginName
bin/cake mongo migrations migrate -p PluginName
```

Plugin entries share the unified `cake_migrations` ledger and are isolated by
the `plugin` tag.

## Running Migrations in a Non-shell Environment

While typical usage is from the command line, migrations can also run
programmatically via the `Migrations` class
(`Crustum\Mongo\Migration\Migrations`) — handy for plugin installers, for
instance:

```php
use Crustum\Mongo\Migration\Migrations;

$migrations = new Migrations();

$status = $migrations->status();
$migrated = $migrations->migrate();
$rolledBack = $migrations->rollback();
$marked = $migrations->markMigrated(20260818001951);
$seeded = $migrations->seed();
```

Methods accept an options array matching the shell command options:

```php
$status = $migrations->status([
    'connection' => 'custom',
    'source' => 'MyMigrationsFolder',
]);
```

The only exception is `markMigrated()`, which expects the version number as the
first argument and the options array as the second. Default parameters can also
be passed to the constructor and overridden per call.

## Upgrading the Journal

`mongo migrations upgrade` backfills the unified-ledger shape on old tracking
data: it ensures the `plugin` field on journal entries that predate plugin
attribution and the unique `(version, plugin)` index. Preview with `--dry-run`:

```bash
bin/cake mongo migrations upgrade --dry-run
```

## Skipping the Dump File Generation

A schema dump (`schema-dump-mongo.lock`) is regenerated every time you migrate,
roll back, or bake a snapshot, to keep the diff baseline current. Skip this
file generation — for instance when deploying — with `--no-lock`:

```bash
bin/cake mongo migrations migrate --no-lock
bin/cake mongo migrations rollback --no-lock
bin/cake bake mongo_migration_snapshot MyMigration --no-lock
```

## Deployment

Update deployment scripts to run migrations when new code is deployed — after
the code is on the servers, before the application code becomes active:

```bash
bin/cake mongo migrations migrate
```

After running migrations, clear the schema cache so the ODM renews collection
metadata. Otherwise you may hit errors about fields not existing when operating
on new fields.

## Alert of Missing Migrations

Use the `PendingMigrationsMiddleware` in local development to alert developers
about new migrations that have not been applied:

```php
use Crustum\Mongo\Middleware\PendingMigrationsMiddleware;

$middlewareQueue
    // ErrorHandler middleware
    ->add(new PendingMigrationsMiddleware([
        // Optionally include plugin migrations to check.
        'plugins' => true,
    ]));
```

The middleware only runs with debug enabled and blocks the request with HTTP
503, telling the developer to run `mongo migrations migrate` (with `-p Plugin`
for plugin scopes). It checks the app `config/MongoMigrations/` folder plus
each configured plugin's `config/MongoMigrations/` folder against the
`cake_migrations` journal. The check is skipped when debug is off or when the
request carries `?skip-middleware-check=1`.
