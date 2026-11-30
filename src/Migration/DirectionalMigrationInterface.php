<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration;

/**
 * Marker for migrations that implement `up()`/`down()` direction methods.
 *
 * Restores `use` compatibility for migration templates copied from
 * cakephp/migrations and gives static analysis a contract for the
 * change-vs-up/down dispatch in `Environment::executeMigration()`.
 * Runtime dispatch keeps a `method_exists()` fallback for migrations that
 * have not adopted the marker yet.
 *
 * @method void up() Applies the migration.
 * @method void down() Reverts the migration.
 * @inspired-by \Migrations\DirectionalMigrationInterface
 */
interface DirectionalMigrationInterface extends MigrationInterface
{
}
