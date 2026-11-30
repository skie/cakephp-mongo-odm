# Running and Managing Migrations

This guide covers the commands you use after writing or generating migration
files. All commands take the common `-p`/`--plugin`, `-c`/`--connection`, and
`-s`/`--source` options. The default connection is `mongo`.

## Applying Migrations

Once you have generated or written your migration file, apply the changes to
your database:

```bash
# Run all the migrations
bin/cake mongo migrations migrate

# Migrate to a specific version using the --target option
bin/cake mongo migrations migrate --target 20260818001951

# Migrate up to a specific date
bin/cake mongo migrations migrate --date 2026-08-18

# Run migrations from a custom source directory
bin/cake mongo migrations migrate --source Alternate

# Run migrations against a different connection
bin/cake mongo migrations migrate --connection my_custom_connection

# Run migrations for a plugin
bin/cake mongo migrations migrate --plugin MyAwesomePlugin

# Record migrations as migrated without executing them
bin/cake mongo migrations migrate --fake
```

> [!NOTE]
> `migrate` has no `--dry-run` flag by design: there is no SQL to echo. To
> preview schema changes before baking them, use
> `mongo migrations diff --dry-run` (see [Snapshots and
> Diffs](snapshots-and-diffs)).

## Reverting Migrations

The `rollback` command undoes previously executed migrations:

```bash
# Roll back to the previous migration
bin/cake mongo migrations rollback

# Roll back to a specific version
bin/cake mongo migrations rollback --target 20260818001951

# Roll back migrations applied on a specific date
bin/cake mongo migrations rollback --date 2026-08-18

# Roll back a specific number of migrations
bin/cake mongo migrations rollback --count 3

# Roll back even if a migration is not reversible
bin/cake mongo migrations rollback --force

# Record the rollback without executing it
bin/cake mongo migrations rollback --fake
```

You can also use the `--source`, `--connection`, and `--plugin` options just
like for the `migrate` command.

A migration rolls back only when every destructive `change()` operation has a
captured pre-image (previous validator, previous field/index definition,
dropped-collection snapshot). Without one, rollback throws
`IrreversibleMigrationException`. See [Writing
Migrations](../guides/writing-migrations).

## Resetting Migrations

The `reset` command rolls back all applied migrations and migrates again from
scratch:

```bash
bin/cake mongo migrations reset
```

It accepts the same `--source`, `--connection`, and `--plugin` options, plus
`--fake` to record the reset without executing it.

## Viewing Migration Status

The `status` command prints a list of all migrations, along with their current
status:

```bash
bin/cake mongo migrations status
```

You can also output the results as JSON:

```bash
bin/cake mongo migrations status --format json
```

You can also use the `--source`, `--connection`, and `--plugin` options just
like for the `migrate` command.

### Cleaning Up Missing Migrations

Migration files deleted from the filesystem stay in the `cake_migrations`
journal and are reported as `MISSING`. Purge them with `--cleanup`:

```bash
bin/cake mongo migrations status --cleanup
```

## Marking a Migration as Migrated

It can sometimes be useful to mark a set of migrations as migrated without
actually running them. In order to do this, use the `mark_migrated` command.

You can mark all migrations as migrated:

```bash
bin/cake mongo migrations mark_migrated
```

You can also mark all migrations up to a specific version using the `--target`
option:

```bash
bin/cake mongo migrations mark_migrated --target 20260818001951
```

If you do not want the targeted migration to be marked as migrated during the
process, use the `--exclude` flag:

```bash
bin/cake mongo migrations mark_migrated --target 20260818001951 --exclude
```

If you wish to mark only the targeted migration as migrated, use the `--only`
flag:

```bash
bin/cake mongo migrations mark_migrated --target 20260818001951 --only
```

You can also use the `--source`, `--connection`, and `--plugin` options just
like for the `migrate` command.

This command also accepts the migration version number as a positional
argument:

```bash
bin/cake mongo migrations mark_migrated 20260818001951
```

If you wish to mark all migrations as migrated, you can use the `all` special
value:

```bash
bin/cake mongo migrations mark_migrated all
```

## Seeds and Upgrades

Seed execution and journal maintenance have their own commands:

```bash
# Run seeders
bin/cake mongo migrations seed [--seed UsersSeed] [--force] [--fake]

# Show recorded seed runs
bin/cake mongo migrations seed_status [--format json]

# Reset seed execution state (with --dry-run to preview)
bin/cake mongo migrations seed_reset [--seed UsersSeed] [--dry-run]

# Backfill the unified journal shape on old tracking data (with --dry-run)
bin/cake mongo migrations upgrade [--dry-run]
```

See [Database Seeding](../guides/seeding) for how to build and use seed
classes, and [Integration and
Deployment](../advanced/integration-and-deployment) for the `upgrade` journal
details.

## Seeding Your Database

Seed classes are a good way to populate your database with default or starter
data. They are also useful for generating data for development environments.

By default, seeds are looked for in the `config/MongoSeeds/` directory of your
application. See [Database Seeding](../guides/seeding) for how to
build and use seed classes.
