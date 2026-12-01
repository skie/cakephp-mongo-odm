<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase;

use Cake\Console\CommandCollection;
use Cake\Core\Configure;
use Cake\Core\PluginApplicationInterface;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\FactoryLocator;
use Cake\Event\Event;
use Cake\Event\EventManager;
use Cake\Http\ServerRequest;
use Cake\ORM\Entity;
use Cake\ORM\Table;
use Cake\View\Form\EntityContext;
use Cake\View\Form\NullContext;
use Cake\View\Helper\FormHelper;
use Cake\View\View;
use Crustum\Mongo\Ignis\Mcp\Tools\MongoDatabaseQuery;
use Crustum\Mongo\Ignis\Mcp\Tools\MongoDatabaseSchema;
use Crustum\Mongo\MongoPlugin;
use Crustum\Mongo\ODM\Locator\CollectionLocator;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use Crustum\Mongo\View\Form\DocumentContext;
use PHPUnit\Framework\Attributes\CoversClass;
use TestApp\Model\Document\Article;

/**
 * Tests the plugin bootstrap, console commands and view hook.
 */
#[CoversClass(MongoPlugin::class)]
class MongoPluginTest extends TestCase
{
    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();

        (new MongoPlugin())->bootstrap($this->createStub(PluginApplicationInterface::class));
    }

    /**
     * Bootstrap registers the shared collection locators.
     *
     * @return void
     */
    public function testBootstrapRegistersCollectionLocators(): void
    {
        $this->assertInstanceOf(CollectionLocator::class, FactoryLocator::get('Collection'));
        $this->assertInstanceOf(CollectionLocator::class, FactoryLocator::get('Mongo'));
    }

    /**
     * Bootstrap merges the Mongo MCP tools into the Ignis config.
     *
     * @return void
     */
    public function testBootstrapRegistersMcpTools(): void
    {
        $included = Configure::read('Ignis.mcp.tools.include');

        $this->assertContains(MongoDatabaseSchema::class, $included);
        $this->assertContains(MongoDatabaseQuery::class, $included);
    }

    /**
     * A non-array config value is reset instead of merged.
     *
     * @return void
     */
    public function testRegisterMcpToolsResetsNonArrayConfig(): void
    {
        $had = Configure::check('Ignis.mcp.tools.include')
            ? Configure::read('Ignis.mcp.tools.include')
            : null;
        Configure::write('Ignis.mcp.tools.include', 'nope');

        try {
            MongoPlugin::registerMcpTools();

            $this->assertSame(
                [MongoDatabaseSchema::class, MongoDatabaseQuery::class],
                Configure::read('Ignis.mcp.tools.include'),
            );
        } finally {
            if ($had === null) {
                Configure::delete('Ignis.mcp.tools.include');
            } else {
                Configure::write('Ignis.mcp.tools.include', $had);
            }
        }
    }

    /**
     * Console registers the Mongo command names.
     *
     * @return void
     */
    public function testConsoleRegistersCommands(): void
    {
        $commands = (new MongoPlugin())->console(new CommandCollection([]));

        foreach (['mongo migrations migrate', 'mongo schema dump', 'bake mongo_migration'] as $name) {
            $this->assertTrue($commands->has($name), 'Missing command: ' . $name);
        }
    }

    /**
     * The view hook provides a document context for Mongo documents.
     *
     * @return void
     */
    public function testViewHookProvidesDocumentContext(): void
    {
        $form = $this->formWithHook();
        $request = new ServerRequest();

        $context = $form->contextFactory()->get($request, [
            'entity' => new Article(['title' => 'T']),
            'collection' => 'Articles',
        ]);

        $this->assertInstanceOf(DocumentContext::class, $context);
    }

    /**
     * The view hook resolves the first document of an iterable entity.
     *
     * @return void
     */
    public function testViewHookProvidesDocumentContextForIterable(): void
    {
        $form = $this->formWithHook();
        $request = new ServerRequest();

        $context = $form->contextFactory()->get($request, [
            'entity' => [new Article(['title' => 'T'])],
            'collection' => 'Articles',
        ]);

        $this->assertInstanceOf(DocumentContext::class, $context);
    }

    /**
     * The view hook ignores entities that are not Mongo documents.
     *
     * @return void
     */
    public function testViewHookIgnoresNonDocuments(): void
    {
        $form = $this->formWithHook();
        $request = new ServerRequest();

        $context = $form->contextFactory()->get($request, [
            'entity' => new Entity(['title' => 'T']),
            'table' => new Table([
                'alias' => 'Articles',
                'table' => 'orders',
                'connection' => ConnectionManager::get('test'),
            ]),
        ]);
        $this->assertInstanceOf(EntityContext::class, $context);

        $context = $form->contextFactory()->get($request, ['entity' => null]);
        $this->assertInstanceOf(NullContext::class, $context);
    }

    /**
     * Dispatch `View.beforeRender` on a fresh view so the plugin hook
     * attaches its `mongo` context provider to the Form helper.
     *
     * @return \Cake\View\Helper\FormHelper
     */
    protected function formWithHook(): FormHelper
    {
        $view = new View(new ServerRequest());
        $view->loadHelper('Form');
        EventManager::instance()->dispatch(new Event('View.beforeRender', $view));

        return $view->Form;
    }
}
