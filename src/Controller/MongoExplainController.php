<?php
declare(strict_types=1);

namespace Crustum\Mongo\Controller;

use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\View\JsonView;
use Crustum\Mongo\Panel\MongoPanel;
use Throwable;

/**
 * Runs a live read-only EXPLAIN for one captured Mongo command.
 *
 * Mirrors `DebugBar\Controller\PanelsController::explain()` without
 * touching DebugBar: never stored, the statement is re-read from the
 * stored panel content and explained on the same connection it was
 * captured on. Only reachable with debug mode on and the Mongo panel
 * enabled.
 */
class MongoExplainController extends Controller
{
    /**
     * Gates the endpoint on debug mode and the Mongo panel.
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event The event.
     * @return void
     * @throws \Cake\Http\Exception\NotFoundException
     */
    public function beforeFilter(EventInterface $event): void
    {
        if (!Configure::read('debug')) {
            throw new NotFoundException('Not available without debug mode on.');
        }

        $panels = (array)Configure::read('DebugBar.panels');
        if (empty($panels['Crustum/Mongo.Mongo'])) {
            throw new NotFoundException('Mongo panel is not enabled.');
        }
    }

    /**
     * Explains one stored execution.
     *
     * @return void
     */
    public function explain(): void
    {
        $this->request->allowMethod(['post']);
        $this->viewBuilder()->setClassName(JsonView::class);

        $body = $this->request->getData();
        if (!isset($body['request_id']) && !isset($body['id'])) {
            $decoded = json_decode((string)$this->request->getBody(), true);
            if (is_array($decoded)) {
                $body = $decoded + $body;
            }
        }

        $requestId = (string)($body['request_id'] ?? $body['id'] ?? '');
        $execution = max(1, (int)($body['execution'] ?? 1));

        if ($requestId === '') {
            $this->set(['error' => 'Request is no longer stored. Reload the page and retry EXPLAIN at once.']);
            $this->viewBuilder()->setOption('serialize', true);

            return;
        }

        try {
            $requests = $this->fetchTable('Crustum/DebugBar.Requests');
            if (!$requests->exists(['id' => $requestId])) {
                throw new NotFoundException('Request is no longer stored.');
            }

            $panels = $this->fetchTable('Crustum/DebugBar.Panels');
            $panel = null;
            foreach ($panels->find()->where(['request_id' => $requestId]) as $row) {
                try {
                    $element = strtolower((string)$row->get('element'));
                    $name = strtolower((string)$row->get('panel'));
                } catch (Throwable) {
                    continue;
                }

                if (str_contains($element, 'mongo') || $name === 'mongo') {
                    $panel = $row;

                    break;
                }
            }
        } catch (Throwable) {
            $this->set(['error' => 'Request is no longer stored.']);
            $this->viewBuilder()->setOption('serialize', true);

            return;
        }

        if ($panel === null) {
            $this->set(['error' => 'This request has no Mongo panel.']);
            $this->viewBuilder()->setOption('serialize', true);

            return;
        }

        // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
        $content = @unserialize((string)$panel->get('content'));
        $groups = is_array($content) ? array_values((array)($content['groups'] ?? [])) : [];
        $item = $groups[$execution - 1] ?? null;
        if (!is_array($item)) {
            $this->set(['error' => 'Execution not found.']);
            $this->viewBuilder()->setOption('serialize', true);

            return;
        }

        $command = $item['command'] ?? null;
        if (!is_array($command) || $command === []) {
            $this->set(['unavailable_reason' => 'EXPLAIN needs the captured command. Recapture with query logging on.']);
            $this->viewBuilder()->setOption('serialize', true);

            return;
        }

        $result = MongoPanel::explainNow((string)($item['connection'] ?? 'default'), $command);
        $this->set($result);
        $this->viewBuilder()->setOption('serialize', true);
    }
}
