<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association\Loader;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\ODM\Association\EmbedOne;
use Crustum\Mongo\ODM\Association\Loader\EmbedLoader;
use Crustum\Mongo\ODM\Association\Loader\LookupLoader;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Document;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the LookupLoader and EmbedLoader classes.
 */
#[CoversClass(LookupLoader::class)]
#[CoversClass(EmbedLoader::class)]
class LoaderTest extends TestCase
{
    /**
     * Test the lookup loader applies the association pipeline to the query.
     *
     * @return void
     */
    public function testLookupLoaderPipesAssociationPipeline(): void
    {
        $query = new class {
            /**
             * @var list<array<string, mixed>>
             */
            public array $pipelines = [];

            /**
             * @param list<array<string, mixed>> $pipeline Pipeline stages.
             * @return void
             */
            public function pipeline(array $pipeline): void
            {
                $this->pipelines[] = $pipeline;
            }
        };
        $association = new class {
            /**
             * @param array<string, mixed> $options Loader options.
             * @return list<array<string, mixed>>
             */
            public function buildPipeline(array $options): array
            {
                return [['$match' => ['active' => true]]];
            }
        };

        $loader = new LookupLoader(['association' => $association]);
        $loaderFn = $loader->buildEagerLoader(['query' => $query]);

        $entities = [new Document(['title' => 'Hello'])];
        $this->assertSame($entities, $loaderFn($entities));
        $this->assertSame([[['$match' => ['active' => true]]]], $query->pipelines);
    }

    /**
     * Test the lookup loader passes entities through without a query.
     *
     * @return void
     */
    public function testLookupLoaderWithoutQuery(): void
    {
        $association = new class {
            /**
             * @param array<string, mixed> $options Loader options.
             * @return list<array<string, mixed>>
             */
            public function buildPipeline(array $options): array
            {
                return [];
            }
        };

        $loader = new LookupLoader(['association' => $association]);
        $loaderFn = $loader->buildEagerLoader([]);

        $entities = [new Document(['title' => 'Hello'])];
        $this->assertSame($entities, $loaderFn($entities));
    }

    /**
     * Test the embed loader delegates to the association eager loader.
     *
     * @return void
     */
    public function testEmbedLoaderHydrates(): void
    {
        $association = new EmbedOne('Profile', new BaseCollection());
        $loader = new EmbedLoader($association);
        $loaderFn = $loader->buildEagerLoader([]);

        $document = new Document(['profile' => ['city' => 'LA']]);
        $result = $loaderFn([$document]);

        $this->assertSame([$document], $result);
        $profile = $document->get('profile');
        $this->assertInstanceOf(Document::class, $profile);
        $this->assertSame('LA', $profile->get('city'));
        $this->assertFalse($document->isDirty('profile'));
    }

    /**
     * Test the embed loader leaves empty values empty.
     *
     * @return void
     */
    public function testEmbedLoaderEmpty(): void
    {
        $association = new EmbedOne('Profile', new BaseCollection());
        $loader = new EmbedLoader($association);
        $loaderFn = $loader->buildEagerLoader([]);

        $document = new Document(['profile' => null]);
        $loaderFn([$document]);

        $this->assertNull($document->get('profile'));
    }
}
