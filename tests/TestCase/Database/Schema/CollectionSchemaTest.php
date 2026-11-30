<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Schema;

use ArrayIterator;
use Cake\Database\Exception\DatabaseException;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Schema\CollectionSchema;
use Crustum\Mongo\Database\Schema\Index;
use Crustum\Mongo\Database\Schema\Validator;
use MongoDB\Collection;
use MongoDB\Database;
use MongoDB\Model\CollectionInfo;
use MongoDB\Model\IndexInfo;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

/**
 * Test case for the CollectionSchema
 */
#[CoversClass(CollectionSchema::class)]
class CollectionSchemaTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\Database\Connection
     */
    protected Connection $connection;

    /**
     * Set up before each test
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = ConnectionManager::get('test_mongo');
    }

    /**
     * Test the name()
     *
     * @return void
     */
    public function testName(): void
    {
        $collection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $collection, $database);
        $this->assertSame('test_users', $schema->name());
    }

    /**
     * Test fields() with programmatically added fields
     *
     * @return void
     */
    public function testFields(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $schema->addField('user_id', ['type' => 'objectid']);
        $schema->addField('title', ['type' => 'string']);
        $schema->addField('body', ['type' => 'string']);

        $fields = $schema->fields();
        $this->assertContains('user_id', $fields);
        $this->assertContains('title', $fields);
        $this->assertContains('body', $fields);
    }

    /**
     * Test field() with programmatically added fields
     *
     * @return void
     */
    public function testField(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $schema->addField('user_id', ['type' => 'objectid']);
        $schema->addField('title', ['type' => 'string', 'comment' => 'Title field']);
        $schema->addField('body', ['type' => 'string']);

        $field = $schema->field('user_id');
        $this->assertNotNull($field);
        $this->assertSame('objectid', $field['type'] ?? null);

        $field = $schema->field('title');
        $this->assertNotNull($field);
        $this->assertSame('string', $field['type'] ?? null);
        $this->assertSame('Title field', $field['comment'] ?? null);

        $this->assertNull($schema->field('nope'));
    }

    /**
     * Test fieldType()
     *
     * @return void
     */
    public function testFieldType(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $schema->addField('user_id', ['type' => 'objectid']);
        $schema->addField('title', ['type' => 'string']);

        $this->assertSame('objectid', $schema->fieldType('user_id'));
        $this->assertSame('string', $schema->fieldType('title'));
        $this->assertNull($schema->fieldType('nope'));
    }

    /**
     * Test addField() method
     *
     * @return void
     */
    public function testAddField(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $result = $schema->addField('name', ['type' => 'string', 'length' => 255]);
        $this->assertSame($schema, $result);

        $field = $schema->getField('name');
        $this->assertNotNull($field);
        $this->assertSame('string', $field['type']);
        $this->assertSame(255, $field['length']);
    }

    /**
     * Test addField() with string type
     *
     * @return void
     */
    public function testAddFieldWithStringType(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $schema->addField('email', 'string');

        $field = $schema->getField('email');
        $this->assertNotNull($field);
        $this->assertSame('string', $field['type']);
    }

    /**
     * Test getField() method
     *
     * @return void
     */
    public function testGetField(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $schema->addField('name', ['type' => 'string']);

        $field = $schema->getField('name');
        $this->assertNotNull($field);
        $this->assertSame('string', $field['type']);

        $this->assertNull($schema->getField('nope'));
    }

    /**
     * Test hasField() method
     *
     * @return void
     */
    public function testHasField(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $schema->addField('name', ['type' => 'string']);
        $this->assertTrue($schema->hasField('name'));
        $this->assertFalse($schema->hasField('nope'));
    }

    /**
     * Test removeField() method
     *
     * @return void
     */
    public function testRemoveField(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $schema->addField('name', ['type' => 'string']);
        $this->assertTrue($schema->hasField('name'));

        $result = $schema->removeField('name');
        $this->assertSame($schema, $result);
        $this->assertFalse($schema->hasField('name'));
    }

    /**
     * Test setFieldType() method
     *
     * @return void
     */
    public function testSetFieldType(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $schema->addField('name', ['type' => 'string']);

        $result = $schema->setFieldType('name', 'text');
        $this->assertSame($schema, $result);

        $this->assertSame('text', $schema->getFieldType('name'));
    }

    /**
     * Test setFieldType() creates field if it doesn't exist
     *
     * @return void
     */
    public function testSetFieldTypeCreatesField(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $schema->setFieldType('new_field', 'integer');
        $this->assertTrue($schema->hasField('new_field'));
        $this->assertSame('integer', $schema->getFieldType('new_field'));
    }

    /**
     * Test typeMap() method
     *
     * @return void
     */
    public function testTypeMap(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $schema->addField('user_id', ['type' => 'objectid']);
        $schema->addField('name', ['type' => 'string']);
        $schema->addField('age', ['type' => 'integer']);

        $typeMap = $schema->typeMap();
        $this->assertSame('objectid', $typeMap['user_id']);
        $this->assertSame('string', $typeMap['name']);
        $this->assertSame('integer', $typeMap['age']);
    }

    /**
     * Test auto-inference of *_id fields as objectid
     *
     * @return void
     */
    public function testAutoInferObjectId(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $schema->addField('user_id', []);
        $schema->addField('post_id', []);

        $typeMap = $schema->typeMap();
        $this->assertSame('objectid', $typeMap['user_id']);
        $this->assertSame('objectid', $typeMap['post_id']);
    }

    /**
     * Test auto-inference of _id field as objectid
     *
     * @return void
     */
    public function testAutoInferPrimaryKey(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $schema->addField('_id', []);
        $schema->addField('id', []);

        $typeMap = $schema->typeMap();
        $this->assertSame('objectid', $typeMap['_id']);
        $this->assertSame('objectid', $typeMap['id']);
    }

    /**
     * Test indexes() method
     *
     * @return void
     */
    public function testIndexes(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $collectiones = $schema->indexes();
        $this->assertIsArray($collectiones);
    }

    /**
     * Test validationRules() method
     *
     * @return void
     */
    public function testValidationRules(): void
    {
        $mongoCollection = $this->connection->getCollection('test_users');
        $database = $this->connection->getDatabase();
        $schema = new CollectionSchema('test_users', $mongoCollection, $database);

        $rules = $schema->validationRules();
        $this->assertIsArray($rules);
    }

    /**
     * Test primaryKey() returns _id.
     *
     * @return void
     */
    public function testPrimaryKey(): void
    {
        $schema = new CollectionSchema('test_users');
        $this->assertSame('_id', $schema->primaryKey());
    }

    /**
     * Test automatic _id is exposed as objectid in the type map.
     *
     * @return void
     */
    public function testAutoIdInTypeMap(): void
    {
        $schema = new CollectionSchema('test_users');
        $typeMap = $schema->typeMap();
        $this->assertSame('objectid', $typeMap['_id']);
    }

    /**
     * Test an explicit _id field type wins over the inferred objectid.
     *
     * @return void
     */
    public function testExplicitIdTypeWins(): void
    {
        $schema = new CollectionSchema('test_users');
        $schema->addField('_id', ['type' => 'string']);

        $this->assertSame('string', $schema->fieldType('_id'));
        $this->assertSame('string', $schema->typeMap()['_id']);
    }

    /**
     * Test BSON type spelling is normalized to the canonical type name.
     *
     * @return void
     */
    public function testBsonTypeNormalization(): void
    {
        $schema = new CollectionSchema('test_users');
        $schema->addField('author_id', ['type' => 'string']);
        $schema->setValidationRules([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'object_id_field' => ['bsonType' => 'objectId'],
                    'long_field' => ['bsonType' => 'long'],
                    'double_field' => ['bsonType' => 'double'],
                    'decimal_field' => ['bsonType' => 'decimal'],
                    'binary_field' => ['bsonType' => 'binData'],
                ],
            ],
        ]);

        $this->assertSame('objectid', $schema->fieldType('object_id_field'));
        $this->assertSame('int64', $schema->fieldType('long_field'));
        $this->assertSame('float', $schema->fieldType('double_field'));
        $this->assertSame('decimal128', $schema->fieldType('decimal_field'));
        $this->assertSame('binary', $schema->fieldType('binary_field'));
    }

    /**
     * Test unknown BSON types remain nullable instead of being guessed.
     *
     * @return void
     */
    public function testUnknownBsonTypeIsNull(): void
    {
        $schema = new CollectionSchema('test_users');
        $schema->setValidationRules([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'weird_field' => ['bsonType' => 'unknownBsonType'],
                ],
            ],
        ]);

        $this->assertNull($schema->fieldType('weird_field'));
    }

    /**
     * Test dotted fieldType() resolves through nested object properties.
     *
     * @return void
     */
    public function testDottedFieldTypeThroughObjects(): void
    {
        $schema = new CollectionSchema('test_users');
        $schema->setValidationRules([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'address' => [
                        'bsonType' => 'object',
                        'properties' => [
                            'city' => ['bsonType' => 'string'],
                            'zip' => ['bsonType' => 'string'],
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertSame('string', $schema->fieldType('address.city'));
        $this->assertSame('string', $schema->fieldType('address.zip'));
        $this->assertNull($schema->fieldType('address.missing'));
        $this->assertNull($schema->fieldType('missing.city'));
    }

    /**
     * Test dotted fieldType() resolves through arrays of objects.
     *
     * @return void
     */
    public function testDottedFieldTypeThroughArrays(): void
    {
        $schema = new CollectionSchema('test_users');
        $schema->setValidationRules([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'comments' => [
                        'bsonType' => 'array',
                        'items' => [
                            'bsonType' => 'object',
                            'properties' => [
                                'author_id' => ['bsonType' => 'objectId'],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertSame('objectid', $schema->fieldType('comments.author_id'));
        $this->assertNull($schema->fieldType('comments.missing'));
    }

    /**
     * Test dotted fieldType() returns null when traversal hits a scalar.
     *
     * @return void
     */
    public function testDottedFieldTypeScalarTraversalFails(): void
    {
        $schema = new CollectionSchema('test_users');
        $schema->setValidationRules([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'title' => ['bsonType' => 'string'],
                ],
            ],
        ]);

        $this->assertNull($schema->fieldType('title.something'));
    }

    /**
     * Test dotted field() returns the leaf definition with validation info.
     *
     * @return void
     */
    public function testDottedField(): void
    {
        $schema = new CollectionSchema('test_users');
        $schema->setValidationRules([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'address' => [
                        'bsonType' => 'object',
                        'properties' => [
                            'city' => ['bsonType' => 'string'],
                        ],
                    ],
                ],
            ],
        ]);

        $field = $schema->field('address.city');
        $this->assertNotNull($field);
        $this->assertSame('string', $field['validation']['bsonType']);

        $this->assertNull($schema->field('address.missing'));
    }

    /**
     * Test typeMap() includes validator-derived types normalized to canonical names.
     *
     * @return void
     */
    public function testTypeMapIncludesValidatorTypes(): void
    {
        $schema = new CollectionSchema('test_users');
        $schema->setValidationRules([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'object_id_field' => ['bsonType' => 'objectId'],
                    'title' => ['bsonType' => 'string'],
                ],
            ],
        ]);

        $typeMap = $schema->typeMap();
        $this->assertSame('objectid', $typeMap['object_id_field']);
        $this->assertSame('string', $typeMap['title']);
        $this->assertSame('objectid', $typeMap['_id']);
    }

    /**
     * Test a validator-declared _id keeps its explicit type.
     *
     * @return void
     */
    public function testExplicitIdValidatorPreserved(): void
    {
        $schema = new CollectionSchema('test_users');
        $schema->setValidationRules([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    '_id' => ['bsonType' => 'string'],
                ],
            ],
        ]);

        $this->assertSame('string', $schema->typeMap()['_id']);
    }

    /**
     * Test building a schema from a field definition map.
     *
     * @return void
     */
    public function testFromFields(): void
    {
        $schema = CollectionSchema::fromFields('test_users', [
            'title' => ['type' => 'string'],
            'author_id' => 'objectid',
        ]);

        $this->assertSame('test_users', $schema->name());
        $this->assertSame('string', $schema->fieldType('title'));
        $this->assertSame('objectid', $schema->fieldType('author_id'));
    }

    /**
     * Test addIndex(), getIndex(), index() and removeIndex().
     *
     * @return void
     */
    public function testAddGetIndexRemoveIndex(): void
    {
        $schema = new CollectionSchema('test_users');

        $this->assertNull($schema->getIndex('title_1'));

        $result = $schema->addIndex('title_1', ['key' => ['title' => 1]]);
        $this->assertSame($schema, $result);

        $index = $schema->getIndex('title_1');
        $this->assertInstanceOf(Index::class, $index);
        $this->assertSame(['title' => 1], $index->getKey());
        $this->assertSame($index, $schema->index('title_1'));
        $this->assertArrayHasKey('title_1', $schema->indexes());

        $this->assertSame($schema, $schema->removeIndex('title_1'));
        $this->assertNull($schema->getIndex('title_1'));
    }

    /**
     * Test index() raises for a missing index.
     *
     * @return void
     */
    public function testIndexThrowsForMissing(): void
    {
        $schema = new CollectionSchema('test_users');

        $this->expectException(DatabaseException::class);
        $schema->index('missing');
    }

    /**
     * Test fieldObject() returns the Field value object.
     *
     * @return void
     */
    public function testFieldObject(): void
    {
        $schema = new CollectionSchema('test_users');
        $schema->addField('title', ['type' => 'string']);

        $field = $schema->fieldObject('title');
        $this->assertSame('title', $field->getName());
        $this->assertSame('string', $field->getType());
    }

    /**
     * Test fieldObject() raises for a missing field.
     *
     * @return void
     */
    public function testFieldObjectThrowsForMissing(): void
    {
        $schema = new CollectionSchema('test_users');

        $this->expectException(DatabaseException::class);
        $schema->fieldObject('missing');
    }

    /**
     * Test field() reports every Mongo index direction via getIndexType().
     *
     * @return void
     */
    public function testFieldIndexTypeMapping(): void
    {
        $cases = [
            'ascending' => ['title' => 1],
            'descending' => ['title' => -1],
            'geo2d' => ['loc' => '2d'],
            'geo2dsphere' => ['loc' => '2dsphere'],
            'text' => ['title' => 'text'],
            'hashed' => ['code' => 'hashed'],
            'unknown' => ['title' => 0],
        ];

        foreach ($cases as $expected => $key) {
            $schema = new CollectionSchema('test_users');
            $fieldName = (string)array_key_first($key);
            $schema->addIndex('idx_' . $fieldName . '_' . $expected, ['key' => $key]);

            $field = $schema->field($fieldName);
            $this->assertNotNull($field);
            $this->assertSame($expected, $field['index']['type'] ?? null);
        }
    }

    /**
     * Test field() merges programmatic, validator and index information.
     *
     * @return void
     */
    public function testFieldWithValidatorAndIndex(): void
    {
        $schema = new CollectionSchema('test_users');
        $schema->addField('title', ['type' => 'string', 'comment' => 'Title']);
        $schema->setValidationRules([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'title' => ['bsonType' => 'string'],
                ],
            ],
        ]);
        $schema->addIndex('title_1', ['key' => ['title' => 1], 'unique' => true]);

        $field = $schema->field('title');
        $this->assertNotNull($field);
        $this->assertSame('string', $field['type'] ?? null);
        $this->assertSame('string', $field['validation']['bsonType'] ?? null);
        $this->assertSame('title_1', $field['index']['name'] ?? null);
        $this->assertSame('ascending', $field['index']['type'] ?? null);
        $this->assertTrue($field['index']['unique'] ?? false);
    }

    /**
     * Test the Cake-compatible column aliases.
     *
     * @return void
     */
    public function testColumnAliases(): void
    {
        $schema = new CollectionSchema('test_users');

        $this->assertSame($schema, $schema->addColumn('title', ['type' => 'string']));
        $this->assertTrue($schema->hasColumn('title'));
        $this->assertSame('string', $schema->getColumn('title')['type'] ?? null);
        $this->assertContains('title', $schema->columns());
        $this->assertSame('string', $schema->getColumnType('title'));
        $this->assertSame('string', $schema->baseColumnType('title'));

        $this->assertSame($schema, $schema->setColumnType('title', 'text'));
        $this->assertSame('text', $schema->getColumnType('title'));

        $this->assertSame($schema, $schema->removeColumn('title'));
        $this->assertFalse($schema->hasColumn('title'));
        $this->assertNull($schema->getColumn('title'));
    }

    /**
     * Test isNullable() across validator and programmatic definitions.
     *
     * @return void
     */
    public function testIsNullable(): void
    {
        $schema = new CollectionSchema('test_users');
        $schema->setValidationRules([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'nickname' => ['bsonType' => ['string', 'null']],
                    'title' => ['bsonType' => 'string'],
                ],
            ],
        ]);
        $schema->addField('flag', ['type' => 'boolean', 'null' => true]);
        $schema->addField('count', ['type' => 'integer']);

        $this->assertTrue($schema->isNullable('nickname'));
        $this->assertFalse($schema->isNullable('title'));
        $this->assertTrue($schema->isNullable('flag'));
        $this->assertFalse($schema->isNullable('count'));
        $this->assertFalse($schema->isNullable('missing'));
    }

    /**
     * Test defaultValues() collects programmatic field defaults.
     *
     * @return void
     */
    public function testDefaultValues(): void
    {
        $schema = new CollectionSchema('test_users');
        $this->assertSame([], $schema->defaultValues());

        $schema->addField('status', ['type' => 'string', 'default' => 'draft']);
        $schema->addField('title', ['type' => 'string']);

        $this->assertSame(['status' => 'draft'], $schema->defaultValues());
    }

    /**
     * Test setOptions() / getOptions().
     *
     * @return void
     */
    public function testOptionsAccessors(): void
    {
        $schema = new CollectionSchema('test_users');
        $this->assertSame([], $schema->getOptions());

        $result = $schema->setOptions(['capped' => true, 'size' => 1024]);
        $this->assertSame($schema, $result);
        $this->assertSame(['capped' => true, 'size' => 1024], $schema->getOptions());
    }

    /**
     * Test validator() / setValidator() and validator precedence in typeMap().
     *
     * @return void
     */
    public function testValidatorAccessors(): void
    {
        $schema = new CollectionSchema('test_users');
        $this->assertInstanceOf(Validator::class, $schema->validator());

        $validator = new Validator([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'title' => ['bsonType' => 'string'],
                    'plain' => ['description' => 'no bsonType here'],
                ],
            ],
        ]);

        $result = $schema->setValidator($validator);
        $this->assertSame($schema, $result);
        $this->assertSame($validator, $schema->validator());
        $this->assertSame('string', $schema->validationRules()['$jsonSchema']['properties']['title']['bsonType']);
        $this->assertSame('string', $schema->typeMap()['title']);

        $schema->addField('title', ['type' => 'text']);
        $this->assertSame('text', $schema->typeMap()['title']);
    }

    /**
     * Test __debugInfo() exposes the schema state.
     *
     * @return void
     */
    public function testDebugInfo(): void
    {
        $schema = new CollectionSchema('test_users');
        $schema->addField('title', ['type' => 'string']);
        $schema->addIndex('title_1', ['key' => ['title' => 1]]);
        $schema->setOptions(['capped' => true]);

        $info = $schema->__debugInfo();
        $this->assertSame('test_users', $info['collection']);
        $this->assertArrayHasKey('title', $info['fields']);
        $this->assertArrayHasKey('title_1', $info['indexes']);
        $this->assertArrayHasKey('$jsonSchema', $info['validator']);
        $this->assertSame('string', $info['typeMap']['title'] ?? null);
        $this->assertSame(['capped' => true], $info['options']);
    }

    /**
     * Test resolveBsonType() variants through fieldType().
     *
     * @return void
     */
    public function testResolveBsonTypeVariants(): void
    {
        $schema = new CollectionSchema('test_users');
        $schema->setValidationRules([
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => [
                    'maybe_title' => ['bsonType' => ['string', 'null']],
                    'nothing' => ['bsonType' => ['null']],
                    'mixed' => ['bsonType' => [42, 'string']],
                    'broken' => ['bsonType' => 42],
                ],
            ],
        ]);

        $this->assertSame('string', $schema->fieldType('maybe_title'));
        $this->assertNull($schema->fieldType('nothing'));
        $this->assertSame('string', $schema->fieldType('mixed'));
        $this->assertNull($schema->fieldType('broken'));
    }

    /**
     * Test the constructor maps driver index types through processIndex().
     *
     * @return void
     */
    public function testConstructorProcessesIndexTypes(): void
    {
        $indexes = [
            new IndexInfo(['key' => ['title' => 'text'], 'name' => 'title_text', 'v' => 2]),
            new IndexInfo(['key' => ['loc' => '2d'], 'name' => 'loc_2d', 'v' => 2]),
            new IndexInfo(['key' => ['geo' => '2dsphere'], 'name' => 'geo_2dsphere', 'v' => 2]),
            new IndexInfo(['key' => ['code' => 'hashed'], 'name' => 'code_hashed', 'v' => 2]),
            new IndexInfo(['key' => ['email' => 1], 'name' => 'email_1', 'v' => 2, 'unique' => true]),
            new IndexInfo(['key' => ['nick' => 1], 'name' => 'nick_1', 'v' => 2, 'sparse' => true]),
        ];
        $collection = $this->createStub(Collection::class);
        $collection->method('listIndexes')->willReturn(new ArrayIterator($indexes));

        $database = $this->createStub(Database::class);
        $database->method('listCollections')->willReturn(new ArrayIterator([
            new CollectionInfo([
                'name' => 'test_users',
                'type' => 'collection',
                'options' => [
                    'validator' => [
                        '$jsonSchema' => [
                            'bsonType' => 'object',
                            'properties' => ['title' => ['bsonType' => 'string']],
                        ],
                    ],
                ],
            ]),
        ]));

        $schema = new CollectionSchema('test_users', $collection, $database);

        $mapped = $schema->indexes();
        $this->assertSame(Index::TEXT, $mapped['title_text']->getType());
        $this->assertSame(Index::GEO_2D, $mapped['loc_2d']->getType());
        $this->assertSame(Index::GEO_2DSPHERE, $mapped['geo_2dsphere']->getType());
        $this->assertSame(Index::HASHED, $mapped['code_hashed']->getType());
        $this->assertSame(Index::UNIQUE, $mapped['email_1']->getType());
        $this->assertTrue($mapped['email_1']->getUnique());
        $this->assertSame(Index::INDEX, $mapped['nick_1']->getType());
        $this->assertTrue($mapped['nick_1']->getSparse());

        $this->assertSame('string', $schema->fieldType('title'));
        $this->assertContains('title', $schema->fields());

        $field = $schema->field('title');
        $this->assertNotNull($field);
        $this->assertSame('text', $field['index']['type'] ?? null);
    }

    /**
     * Test the constructor keeps an empty validator when the database
     * reports no collection info.
     *
     * @return void
     */
    public function testConstructorWithoutCollectionInfo(): void
    {
        $collection = $this->createStub(Collection::class);
        $collection->method('listIndexes')->willReturn(new ArrayIterator([]));

        $database = $this->createStub(Database::class);
        $database->method('listCollections')->willReturn(new ArrayIterator([]));

        $schema = new CollectionSchema('test_users', $collection, $database);

        $this->assertSame([], $schema->indexes());
        $this->assertSame(['$jsonSchema' => [
            'bsonType' => 'object',
            'properties' => [],
            'additionalProperties' => true,
        ]], $schema->validationRules());
    }

    /**
     * Test the constructor falls back to an empty validator when
     * introspection fails.
     *
     * @return void
     */
    public function testConstructorIgnoresDatabaseErrors(): void
    {
        $collection = $this->createStub(Collection::class);
        $collection->method('listIndexes')->willReturn(new ArrayIterator([]));

        $database = $this->createStub(Database::class);
        $database->method('listCollections')->willThrowException(new RuntimeException('gone'));

        $schema = new CollectionSchema('test_users', $collection, $database);

        $this->assertSame(['$jsonSchema' => [
            'bsonType' => 'object',
            'properties' => [],
            'additionalProperties' => true,
        ]], $schema->validationRules());
    }
}
