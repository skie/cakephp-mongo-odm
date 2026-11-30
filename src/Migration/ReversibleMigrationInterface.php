<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration;

/**
 * Marker for migrations that implement a reversible `change()` method.
 *
 * Restores `use` compatibility for migration templates copied from
 * cakephp/migrations and gives static analysis a contract for the
 * change-vs-up/down dispatch in `Environment::executeMigration()`.
 * Runtime dispatch keeps a `method_exists()` fallback for migrations that
 * have not adopted the marker yet.
 *
 * @method void change() Applies (and auto-reverses) the migration.
 * @inspired-by \Migrations\ReversibleMigrationInterface
 */
interface ReversibleMigrationInterface extends MigrationInterface
{
}
