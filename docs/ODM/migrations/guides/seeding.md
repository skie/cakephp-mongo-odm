# Database Seeding

Seed classes are a great way to easily fill your database with data after it is
created. By default, they are stored in the `config/MongoSeeds` directory. Seed
runs are tracked in the `_seeds` collection, so completed seeds are not re-run.

> [!NOTE]
> Database seeding is entirely optional, and Migrations does not create a
> `MongoSeeds` directory by default.

## Creating a New Seed Class

Generate a new seed class with `bake mongo_seed`:

```bash
bin/cake bake mongo_seed Articles
```

This generates a named class extending `Crustum\Mongo\Migration\BaseSeed`:

```php
<?php
declare(strict_types=1);

use Crustum\Mongo\Migration\BaseSeed;

class ArticlesSeed extends BaseSeed
{
    /**
     * Run Method.
     *
     * Write your database seed using this method.
     *
     * @return void
     */
    public function run(): void
    {
    }
}
```

Use `--force` to overwrite an existing seed with the same name, `--plugin` to
bake into a plugin, and `--connection` to target a non-default connection.

## The Run Method

The `run()` method is invoked when you execute
`bin/cake mongo migrations seed`. Use it to insert your data.

## Seed Execution Tracking

By default, a seed runs once. Re-running records is skipped with an "already
executed" message unless you pass `--force`:

```bash
bin/cake mongo migrations seed --seed ArticlesSeed --force
```

Check recorded runs and reset them without re-running:

```bash
bin/cake mongo migrations seed_status
bin/cake mongo migrations seed_reset --dry-run
bin/cake mongo migrations seed_reset --seed ArticlesSeed
```

Plugin seeds are tracked with their plugin name; pass `--plugin` to see or
reset them. `--fake` on `seed` records seeds as executed without running them.

## Idempotent Seeds

Seeds designed to run repeatedly (configuration or reference data) override
`isIdempotent()`:

```php
public function isIdempotent(): bool
{
    return true;
}
```

Idempotent seeds run every time and are re-recorded (`removeSeedFromLog`, then
`seedExecuted`), so `run()` must be safe to repeat — use `insertOrSkip()` or
`insertOrUpdate()` below.

## Inserting Data

Seed classes insert through `BaseSeed`, never through `Collection` (which is
schema-only by contract). Documents are written with `bulkWrite`:

```php
public function run(): void
{
    $this->insert('articles', [
        ['title' => 'First post'],
        ['title' => 'Second post'],
    ]);
}
```

### Insert or Skip

`insertOrSkip($collection, $data, $filter = [])` inserts unless a document
already matches the filter:

```php
$this->insertOrSkip('settings', ['key' => 'theme', 'value' => 'dark'], ['key' => 'theme']);
```

### Insert or Update (Upsert)

`insertOrUpdate($collection, $data, $filter = [])` inserts, or updates the
matched document when the filter hits (an `updateOne` with `upsert: true`):

```php
$this->insertOrUpdate('settings', ['key' => 'theme', 'value' => 'dark'], ['key' => 'theme']);
```

> [!WARNING]
> The Mongo signature is `($collection, $data, $filter)` — there are no
> `$updateColumns` / `$conflictColumns` arguments. A legacy 4-argument call
> throws a descriptive migration-guide error instead of silently mis-binding.

Use `hasCollection($name)` to branch on live state before inserting.

## Calling a Seed from Another Seed

Order seed execution with `getDependencies()` or call seeds explicitly:

```php
public function getDependencies(): array
{
    return ['UsersSeed', 'ShopItemsSeed'];
}
```

```php
public function run(): void
{
    $this->call('AnotherSeed');
    // Plugin dot syntax:
    $this->call('PluginName.FromPluginSeed');
}
```

`call()` resolves short and `Seed`-suffixed names identically and inherits
`plugin`/`source` from the seed config. Dependencies that already ran are
skipped unless `--force` is used.

## The Should Execute Method

`shouldExecute()` runs before the seed executes and can skip it. It returns
`true` by default; override it in your seed class.
