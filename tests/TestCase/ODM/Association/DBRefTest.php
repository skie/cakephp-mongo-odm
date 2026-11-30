<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\Association\DBRef;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Document;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use MongoDB\BSON\ObjectId;
use MongoDB\Model\BSONDocument;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DBRef::class)]
class DBRefTest extends TestCase
{
    /**
     * @param array<string, mixed> $options Association options.
     * @return \Crustum\Mongo\ODM\Association\DBRef
     */
    protected function association(array $options = []): DBRef
    {
        return new DBRef('Author', new BaseCollection(), $options + ['collection' => 'authors']);
    }

    public function testCreateRefUsesCollectionAndDocumentId(): void
    {
        $association = new DBRef('Author', new BaseCollection(), ['collection' => 'authors']);
        $document = new Document(['_id' => new ObjectId('507f1f77bcf86cd799439011')]);
        $ref = $association->createRef($document);

        $this->assertInstanceOf(BSONDocument::class, $ref);
        $this->assertEquals([
            '$ref' => 'authors',
            '$id' => new ObjectId('507f1f77bcf86cd799439011'),
        ], $ref->getArrayCopy());
    }

    /**
     * Test createRef() defaults the collection to the alias.
     *
     * @return void
     */
    public function testCreateRefDefaultsCollectionToAlias(): void
    {
        $association = new DBRef('Author', new BaseCollection());
        $document = new Document(['_id' => new ObjectId('507f1f77bcf86cd799439011')]);

        $this->assertSame('Author', $association->createRef($document)->getArrayCopy()['$ref']);
    }

    /**
     * Test the collection accessors and the relationship type.
     *
     * @return void
     */
    public function testCollectionAndType(): void
    {
        $association = $this->association();

        $this->assertSame('authors', $association->getCollection());
        $this->assertSame(DBRef::ONE_TO_ONE, $association->type());
        $this->assertSame($association, $association->setCollection('writers'));
        $this->assertSame('writers', $association->getCollection());
    }

    /**
     * Test buildPipeline() needs no stages for DBRef hydration.
     *
     * @return void
     */
    public function testBuildPipelineIsEmpty(): void
    {
        $this->assertSame([], $this->association()->buildPipeline());
    }

    /**
     * Test hydrate() wraps plain data without a connection.
     *
     * @return void
     */
    public function testHydrateArray(): void
    {
        $document = $this->association()->hydrate(['name' => 'Ada']);

        $this->assertInstanceOf(Document::class, $document);
        $this->assertSame('Ada', $document->get('name'));
    }

    /**
     * Test hydrate() converts BSON documents to arrays.
     *
     * @return void
     */
    public function testHydrateBsonDocument(): void
    {
        $document = $this->association()->hydrate(new BSONDocument(['name' => 'Ada']));

        $this->assertInstanceOf(Document::class, $document);
        $this->assertSame('Ada', $document->get('name'));
    }

    /**
     * Test hydrate() resolves `$ref`/`$id` pairs through a connection.
     *
     * @return void
     */
    public function testHydrateResolvesThroughConnection(): void
    {
        $store = new class {
            /**
             * @param array<string, mixed> $filter Lookup filter.
             * @return array<string, mixed>
             */
            public function findOne(array $filter): array
            {
                return ['_id' => $filter['_id'], 'name' => 'Ada'];
            }
        };
        $connection = new class ($store) {
            /**
             * @param object $store Inner store.
             */
            public function __construct(private object $store)
            {
            }

            /**
             * @param string $name Collection name.
             * @return object
             */
            public function getCollection(string $name): object
            {
                return $this->store;
            }
        };

        $document = $this->association()->hydrate(
            new BSONDocument(['$ref' => 'authors', '$id' => 'abc']),
            ['connection' => $connection],
        );

        $this->assertSame('Ada', $document->get('name'));
    }

    /**
     * Test hydrate() falls back to an empty document when nothing resolves.
     *
     * @return void
     */
    public function testHydrateMissingRefResolvesEmpty(): void
    {
        $store = new class {
            /**
             * @param array<string, mixed> $filter Lookup filter.
             * @return array<string, mixed>|null
             */
            public function findOne(array $filter): ?array
            {
                return null;
            }
        };
        $connection = new class ($store) {
            /**
             * @param object $store Inner store.
             */
            public function __construct(private object $store)
            {
            }

            /**
             * @param string $name Collection name.
             * @return object
             */
            public function getCollection(string $name): object
            {
                return $this->store;
            }
        };

        $document = $this->association()->hydrate(
            ['$ref' => 'authors', '$id' => 'abc'],
            ['connection' => $connection],
        );

        $this->assertInstanceOf(Document::class, $document);
        $this->assertNull($document->get('name'));
    }

    /**
     * Test the eager loader hydrates DBRef values in place.
     *
     * @return void
     */
    public function testEagerLoader(): void
    {
        $association = $this->association();
        $loader = $association->eagerLoader([]);

        $plain = new Document(['author' => ['$ref' => 'authors', '$id' => 'abc']]);
        $bson = new Document(['author' => new BSONDocument(['name' => 'Ada'])]);
        $scalar = new Document(['author' => 'plain']);

        $result = $loader([$plain, $bson, $scalar]);

        $this->assertSame([$plain, $bson, $scalar], $result);
        $this->assertInstanceOf(Document::class, $plain->get('author'));
        $this->assertInstanceOf(Document::class, $bson->get('author'));
        $this->assertSame('Ada', $bson->get('author')->get('name'));
        $this->assertSame('plain', $scalar->get('author'));
        $this->assertFalse($plain->isDirty('author'));
    }
}
