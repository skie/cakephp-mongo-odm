<?php
declare(strict_types=1);

namespace Crustum\Mongo\Panel;

use Cake\Log\Engine\BaseLog;
use Stringable;

/**
 * Cake Log engine capturing MongoDB command logs for the panel.
 *
 * Attaches to the same scopes the Mongo query logger writes
 * (`mongoQueriesLog`, `mongo.database.queries`), mirroring the Telescope
 * watcher path, so no Mongo core changes are needed. One engine per
 * request is enough — registration is idempotent.
 */
class MongoCaptureLog extends BaseLog
{
    /**
     * Log scopes carrying Mongo command records.
     *
     * @var list<string>
     */
    public const SCOPES = ['mongoQueriesLog', 'mongo.database.queries'];

    /**
     * @inheritDoc
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $command = $context['command'] ?? null;
        if (!is_array($command) || $command === []) {
            return;
        }

        MongoPanel::capture($context);
    }
}
