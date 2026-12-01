<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM;

use Crustum\Mongo\ODM\EagerLoadable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the contain-tree node value object.
 *
 * No database is involved: the node only carries the association instance,
 * loading options and tree paths.
 */
#[CoversClass(EagerLoadable::class)]
class EagerLoadableTest extends TestCase
{
    /**
     * Defaults expose the constructor arguments.
     *
     * @return void
     */
    public function testDefaults(): void
    {
        $node = new EagerLoadable('Authors');

        $this->assertSame('Authors', $node->name());
        $this->assertNull($node->instance());
        $this->assertSame([], $node->getConfig());
        $this->assertSame('', $node->aliasPath());
        $this->assertNull($node->propertyPath());
        $this->assertFalse($node->canBeJoined());
        $this->assertNull($node->forMatching());
        $this->assertNull($node->targetProperty());
        $this->assertSame([], $node->associations());
    }

    /**
     * Fluent setters replace node state.
     *
     * @return void
     */
    public function testFluentSetters(): void
    {
        $node = new EagerLoadable('Authors', null, [], 'Articles.Authors', 'authors', true, true, 'authors');

        $this->assertSame('Articles.Authors', $node->aliasPath());
        $this->assertSame('authors', $node->propertyPath());
        $this->assertTrue($node->canBeJoined());
        $this->assertTrue($node->forMatching());
        $this->assertSame('authors', $node->targetProperty());

        $child = new EagerLoadable('Tags');
        $this->assertSame($node, $node->addAssociation('Tags', $child));
        $this->assertSame(['Tags' => $child], $node->associations());

        $replacement = new EagerLoadable('Comments');
        $this->assertSame($node, $node->setAssociations(['Comments' => $replacement]));
        $this->assertSame(['Comments' => $replacement], $node->associations());

        $this->assertSame($node, $node->setCanBeJoined(false));
        $this->assertFalse($node->canBeJoined());

        $this->assertSame($node, $node->setConfig(['matching' => true]));
        $this->assertSame(['matching' => true], $node->getConfig());
    }

    /**
     * Contain rendering nests child nodes.
     *
     * @return void
     */
    public function testAsContainArray(): void
    {
        $node = new EagerLoadable('Authors', null, ['fields' => ['name']]);
        $node->addAssociation('Tags', new EagerLoadable('Tags'));

        $this->assertSame(
            ['Authors' => [
                'associations' => ['Tags' => ['associations' => [], 'config' => []]],
                'config' => ['fields' => ['name']],
            ]],
            $node->asContainArray(),
        );
    }

    /**
     * Cloning detaches child nodes.
     *
     * @return void
     */
    public function testCloneDetachesChildren(): void
    {
        $node = new EagerLoadable('Authors');
        $child = new EagerLoadable('Tags');
        $node->addAssociation('Tags', $child);

        $clone = clone $node;

        $this->assertNotSame($child, $clone->associations()['Tags']);
        $this->assertEquals($child, $clone->associations()['Tags']);

        $clone->associations()['Tags']->setConfig(['fields' => ['name']]);
        $this->assertSame([], $child->getConfig());
    }
}
