<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Schema\CollectionSchema;
use Crustum\Mongo\Database\Schema\Validator;
use Crustum\Mongo\Migration\Migration\SchemaDiff;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the SchemaDiff desired-vs-actual diff engine used by
 * `mongo migrations diff` and `bake mongo_migration_diff`.
 */
#[CoversClass(SchemaDiff::class)]
class SchemaDiffTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\Migration\Migration\SchemaDiff
     */
    protected SchemaDiff $diff;

    /**
     * Set up before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->diff = new SchemaDiff();
    }

    /**
     * Returns a sample articles collection schema.
     *
     * @return \Crustum\Mongo\Database\Schema\CollectionSchema
     */
    protected function articlesSchema(): CollectionSchema
    {
        $schema = new CollectionSchema('mig_articles');
        $schema->setValidator(new Validator([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'title' => ['bsonType' => 'string'],
                    'author_id' => ['bsonType' => 'objectId'],
                ],
                'additionalProperties' => true,
            ],
        ]));
        $schema->addIndex('author_id_1', [
            'key' => ['author_id' => 1],
        ]);

        return $schema;
    }

    /**
     * Test identical schemas produce no operations.
     *
     * @return void
     */
    public function testNoDifferences(): void
    {
        $desired = ['mig_articles' => $this->articlesSchema()];
        $actual = $desired;

        $this->assertSame([], $this->diff->diff($desired, $actual));
    }

    /**
     * Test a brand-new collection emits a createCollection operation carrying
     * the validator, plus createIndex operations for its indexes.
     *
     * @return void
     */
    public function testCreateCollection(): void
    {
        $desired = ['mig_articles' => $this->articlesSchema()];

        $operations = $this->diff->diff($desired, []);

        $this->assertCount(2, $operations);

        $this->assertSame('createCollection', $operations[0]['type']);
        $this->assertSame('mig_articles', $operations[0]['collection']);
        $this->assertSame(
            $this->articlesSchema()->validator()->toArray(),
            $operations[0]['options']['validator'],
        );

        $this->assertSame('createIndex', $operations[1]['type']);
        $this->assertSame('author_id_1', $operations[1]['name']);
        $this->assertSame(['author_id' => 1], $operations[1]['key']);
    }

    /**
     * Test a brand-new collection with indexes emits createIndex operations so
     * a fresh-database diff does not silently lose the indexes.
     *
     * @return void
     */
    public function testCreateCollectionEmitsIndexOps(): void
    {
        $desired = ['mig_articles' => $this->articlesSchema()];

        $operations = $this->diff->diff($desired, []);

        $indexOps = array_values(array_filter(
            $operations,
            fn(array $op): bool => $op['type'] === 'createIndex',
        ));

        $this->assertCount(1, $indexOps);
        $this->assertSame('author_id_1', $indexOps[0]['name']);
        $this->assertSame(['author_id' => 1], $indexOps[0]['key']);
    }

    /**
     * Test a validator change on an existing collection emits setValidator.
     *
     * @return void
     */
    public function testValidatorChange(): void
    {
        $desired = ['mig_articles' => $this->articlesSchema()];

        $actualSchema = new CollectionSchema('mig_articles');
        $actualSchema->setValidator(new Validator([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'title' => ['bsonType' => 'string'],
                    'author_id' => ['bsonType' => 'objectId'],
                    'slug' => ['bsonType' => 'string'],
                ],
                'additionalProperties' => true,
            ],
        ]));
        $actualSchema->addIndex('author_id_1', [
            'key' => ['author_id' => 1],
        ]);
        $actual = ['mig_articles' => $actualSchema];

        $operations = $this->diff->diff($desired, $actual);

        $this->assertCount(1, $operations);
        $this->assertSame('setValidator', $operations[0]['type']);
        $this->assertSame('mig_articles', $operations[0]['collection']);
        $this->assertSame(
            $this->articlesSchema()->validator()->toArray(),
            $operations[0]['validator'],
        );
    }

    /**
     * Test a missing index on an existing collection emits createIndex.
     *
     * @return void
     */
    public function testAddIndex(): void
    {
        $desired = ['mig_articles' => $this->articlesSchema()];

        $actualSchema = new CollectionSchema('mig_articles');
        $actualSchema->setValidator(new Validator([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'title' => ['bsonType' => 'string'],
                    'author_id' => ['bsonType' => 'objectId'],
                ],
                'additionalProperties' => true,
            ],
        ]));
        $actual = ['mig_articles' => $actualSchema];

        $operations = $this->diff->diff($desired, $actual);

        $this->assertCount(1, $operations);
        $this->assertSame('createIndex', $operations[0]['type']);
        $this->assertSame('mig_articles', $operations[0]['collection']);
        $this->assertSame('author_id_1', $operations[0]['name']);
        $this->assertSame(['author_id' => 1], $operations[0]['key']);
    }

    /**
     * Test an index present in the database but not desired emits dropIndex.
     *
     * @return void
     */
    public function testDropIndex(): void
    {
        $desired = ['mig_articles' => $this->articlesSchema()];

        $actualSchema = new CollectionSchema('mig_articles');
        $actualSchema->setValidator(new Validator([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'title' => ['bsonType' => 'string'],
                    'author_id' => ['bsonType' => 'objectId'],
                ],
                'additionalProperties' => true,
            ],
        ]));
        $actualSchema->addIndex('author_id_1', [
            'key' => ['author_id' => 1],
        ]);
        $actualSchema->addIndex('legacy_slug_1', [
            'key' => ['slug' => 1],
        ]);
        $actual = ['mig_articles' => $actualSchema];

        $operations = $this->diff->diff($desired, $actual);

        $this->assertCount(1, $operations);
        $this->assertSame('dropIndex', $operations[0]['type']);
        $this->assertSame('mig_articles', $operations[0]['collection']);
        $this->assertSame('legacy_slug_1', $operations[0]['name']);
    }

    /**
     * Test a same-named index with changed options emits drop then create.
     *
     * Comparing names alone would silently keep the stale definition.
     *
     * @return void
     */
    public function testIndexChangeEmitsDropAndCreate(): void
    {
        $desired = new CollectionSchema('mig_articles');
        $desired->setValidator(new Validator([
            '$jsonSchema' => ['bsonType' => 'object', 'properties' => []],
        ]));
        $desired->addIndex('email_1', [
            'key' => ['email' => 1],
            'unique' => true,
        ]);

        $actual = new CollectionSchema('mig_articles');
        $actual->setValidator(new Validator([
            '$jsonSchema' => ['bsonType' => 'object', 'properties' => []],
        ]));
        $actual->addIndex('email_1', [
            'key' => ['email' => 1],
        ]);

        $operations = $this->diff->diff(['mig_articles' => $desired], ['mig_articles' => $actual]);

        $this->assertCount(2, $operations);
        $this->assertSame('dropIndex', $operations[0]['type']);
        $this->assertSame('email_1', $operations[0]['name']);
        $this->assertSame('createIndex', $operations[1]['type']);
        $this->assertSame('email_1', $operations[1]['name']);
        $this->assertSame(['email' => 1], $operations[1]['key']);
    }

    /**
     * Test a reordered validator emits no operations.
     *
     * Key order is not significant in `$jsonSchema`; only content matters.
     *
     * @return void
     */
    public function testReorderedValidatorEmitsNothing(): void
    {
        $desired = new CollectionSchema('mig_articles');
        $desired->setValidator(new Validator([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'title' => ['bsonType' => 'string'],
                    'author_id' => ['bsonType' => 'objectId'],
                ],
                'additionalProperties' => true,
            ],
        ]));

        $actual = new CollectionSchema('mig_articles');
        $actual->setValidator(new Validator([
            '$jsonSchema' => [
                'additionalProperties' => true,
                'properties' => [
                    'author_id' => ['bsonType' => 'objectId'],
                    'title' => ['bsonType' => 'string'],
                ],
                'bsonType' => 'object',
            ],
        ]));

        $this->assertSame([], $this->diff->diff(['mig_articles' => $desired], ['mig_articles' => $actual]));
    }

    /**
     * Test a collection present in the database but not desired emits dropCollection.
     *
     * @return void
     */
    public function testDropCollection(): void
    {
        $actualSchema = new CollectionSchema('legacy');
        $actual = ['legacy' => $actualSchema];

        $operations = $this->diff->diff([], $actual);

        $this->assertCount(1, $operations);
        $this->assertSame('dropCollection', $operations[0]['type']);
        $this->assertSame('legacy', $operations[0]['collection']);
    }

    /**
     * Test multiple differences emit operations in a stable order.
     *
     * @return void
     */
    public function testMixedOperations(): void
    {
        $desired = ['mig_articles' => $this->articlesSchema()];

        $postsSchema = new CollectionSchema('posts');
        $desired['posts'] = $postsSchema;

        $actualSchema = new CollectionSchema('mig_articles');
        $actualSchema->setValidator(new Validator());

        $actual = ['mig_articles' => $actualSchema];

        $legacySchema = new CollectionSchema('legacy');
        $actual['legacy'] = $legacySchema;

        $operations = $this->diff->diff($desired, $actual);

        $types = array_column($operations, 'type');
        $this->assertSame('setValidator', $types[0]);
        $this->assertContains('createIndex', $types);
        $this->assertContains('createCollection', $types);
        $this->assertContains('dropCollection', $types);
        $this->assertSame('posts', $operations[array_search('createCollection', $types, true)]['collection']);
        $this->assertSame('legacy', $operations[array_search('dropCollection', $types, true)]['collection']);
    }
}
