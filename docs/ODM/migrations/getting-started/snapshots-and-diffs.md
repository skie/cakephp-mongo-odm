# Snapshots and Diffs

This guide covers bootstrapping migrations from an existing database and
generating migration diffs from schema changes.

## Generating Migration Snapshots from an Existing Database

If you have a pre-existing database and want to start using migrations, or want
to version-control the initial schema of your application, run
`bake mongo_migration_snapshot`:

```bash
bin/cake bake mongo_migration_snapshot Initial
```

It will generate a migration file called `YYYYMMDDHHMMSS_Initial.php`
containing all the create statements for all collections in your database.

By default, the snapshot is read from the `mongo` connection. If you need to
bake a snapshot from a different datasource, use the `--connection` option:

```bash
bin/cake bake mongo_migration_snapshot Initial --connection my_other_connection
```

If you want to generate a snapshot without marking it as migrated, for example
for use in unit tests, use the `--generate-only` flag:

```bash
bin/cake bake mongo_migration_snapshot Initial --generate-only
```

This will create the migration file but will not add an entry to the migrations
tracking collection, allowing you to move the file to a different location
without causing `MISSING` status issues.

To bake a snapshot for a plugin, use the `--plugin` option:

```bash
bin/cake bake mongo_migration_snapshot Initial --plugin MyPlugin
```

> [!NOTE]
> When baking a snapshot for a plugin, the migration files will be created in
> your plugin's `config/MongoMigrations` directory.

Be aware that when you bake a snapshot, it is automatically added to the
migrations log collection as migrated unless you use `--generate-only`.

## Generating a Diff

As migrations are applied and rolled back, the migrations layer generates a
dump file of your schema. If you make manual changes to your database schema
outside of migrations, you can use `bake mongo_migration_diff` (or
`mongo migrations diff` directly) to generate a migration file that captures
the difference between the current schema dump file and the database schema:

```bash
bin/cake bake mongo_migration_diff NameOfTheMigrations
```

By default, the diff is computed against the `mongo` connection. If you need to
bake a diff from a different datasource, use the `--connection` option:

```bash
bin/cake bake mongo_migration_diff NameOfTheMigrations --connection my_other_connection
```

The diff compares index keys **and** options (a changed definition bakes a
drop plus a create) and normalizes validator key order, so reordered
`$jsonSchema` keys alone never produce phantom `setValidator` operations.

Destructive diffs need explicit consent: if the diff would drop collections,
baking aborts with an error unless you pass `--allow-drops`. Preview the
operations without baking anything with `--dry-run`:

```bash
# Preview only, bakes nothing
bin/cake bake mongo_migration_diff NameOfTheMigrations --dry-run

# Allow baked dropCollection operations
bin/cake bake mongo_migration_diff NameOfTheMigrations --allow-drops
```

The same flags exist on `mongo migrations diff`, which `bake
mongo_migration_diff` forwards to. Baked diffs intentionally carry an empty
`down()` method: diffs describe forward drift, and safe rollback of a
drop-containing diff cannot be inferred.

If you want to use the diff feature on an application that already has a
migrations history, you need to manually create the dump file that will be used
as comparison:

```bash
bin/cake mongo schema dump
```

The database state must be the same as it would be if you had just migrated all
your migrations before you create a dump file. Once the dump file is generated,
you can start doing changes in your database and use
`bake mongo_migration_diff` whenever you need to capture them.

> [!NOTE]
> Migration diff generation cannot detect field renamings. A rename shows up
> as a drop plus an add — rename the field in a hand-written migration with
> `renameField()` instead (see [Writing
> Migrations](../guides/writing-migrations)).

## Generating a Dump File

The dump command creates a file to be used with `bake mongo_migration_diff`:

```bash
bin/cake mongo schema dump
```

Each generated dump file is specific to the connection it is generated from.
This allows `bake mongo_migration_diff` to properly compute diffs when your
application is dealing with multiple databases.

Dump files are created in the same directory as your migration files. By
default this is `config/MongoMigrations/schema-dump-mongo.lock`.

You can also use the `--source`, `--connection`, and `--plugin` options just
like for the `migrate` command.
