<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Orm\Bridge;

use Cake\ORM\Association as CakeAssociation;
use Cake\ORM\Association\BelongsTo;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Orm\Bridge\DBRef as BridgeDBRef;
use Crustum\Mongo\Orm\Bridge\Proxy\DBRefProxy;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the Direction-1 DBRef bridge proxy constructor passthrough.
 */
#[CoversClass(DBRefProxy::class)]
class DBRefProxyTest extends TestCase
{
    /**
     * Test the proxy adopts the bridge configuration as a BelongsTo.
     *
     * @return void
     */
    public function testConstructor(): void
    {
        $source = new Table(['alias' => 'Files']);
        $bridge = new BridgeDBRef('FileRef', $source, [
            'property' => 'file',
            'foreignKey' => 'file_ref',
            'bindingKey' => '_id',
        ]);
        $proxy = new DBRefProxy('FileRef', $source, $bridge);

        $this->assertInstanceOf(BelongsTo::class, $proxy);
        $this->assertSame('file', $proxy->getProperty());
        $this->assertSame('file_ref', $proxy->getForeignKey());
        $this->assertSame('_id', $proxy->getBindingKey());
        $this->assertSame(CakeAssociation::STRATEGY_SELECT, $proxy->getStrategy());
        $this->assertSame($source, $proxy->getSource());
    }
}
