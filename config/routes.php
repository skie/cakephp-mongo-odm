<?php
declare(strict_types=1);

use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Routing\RouteBuilder;

/**
 * Mongo plugin routes.
 *
 * The explain endpoint only exists while DebugBar is loaded and the Mongo
 * panel is enabled — otherwise the route is never connected. The
 * controller re-checks both at request time, so stale route caches cannot
 * expose it after the panel was switched off.
 *
 * @var \Cake\Routing\RouteBuilder $routes
 */
$debugPanels = (array)Configure::read('DebugBar.panels');
$mongoPanel = Plugin::isLoaded('Crustum/DebugBar')
    && !empty($debugPanels['Crustum/Mongo.Mongo']);

$routes->plugin(
    'Crustum/Mongo',
    function (RouteBuilder $builder) use ($mongoPanel): void {
        if ($mongoPanel) {
            $builder->connect('/explain', ['controller' => 'MongoExplain', 'action' => 'explain']);
        }

        $builder->fallbacks();
    },
    ['path' => '/mongo']
);
