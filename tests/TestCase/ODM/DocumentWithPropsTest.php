<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM;

use Cake\Datasource\EntityTrait;
use Cake\Datasource\Exception\MissingPropertyException;
use Crustum\Mongo\ODM\Document;
use InvalidArgumentException;
use Mockery;
use MongoDB\BSON\ObjectId;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionClass;
use ReflectionProperty;
use stdClass;
use TestApp\Model\Document\DocumentWithProps;

// phpcs:ignoreFile - PHPCS barfs on this file for some reason
/**
 * Document with concrete properties test case.
 *
 * @ported-from \Cake\Test\TestCase\ORM\EntityWithConcretePropertiesTest
 */
#[CoversClass(Document::class)]
class DocumentWithPropsTest extends TestCase
{
    /**
     * Tests setting a single property in a document without custom setters
     */
    public function testSetOneParamNoSetters(): void
    {
        $document = new class extends Document {
            protected int $id;

            protected string $foo;
        };

        $this->assertNull($document->getOriginal('foo'));
        $document->set('foo', 'bar', ['asOriginal' => true]);
        $this->assertSame('bar', $document->foo);
        $this->assertSame('bar', $document->getOriginal('foo'));

        $document->set('foo', 'baz');
        $this->assertSame('baz', $document->foo);
        $this->assertSame('bar', $document->getOriginal('foo'));

        $document->set('id', 1, ['asOriginal' => true]);
        $this->assertSame(1, $document->id);
        $this->assertSame(1, $document->getOriginal('id'));
        $this->assertSame('bar', $document->getOriginal('foo'));

        // Test setting restricted properties does not cause issues.
        $document->set('virtual', 'value');
        $this->assertSame('value', $document->virtual);
    }

    /**
     * Tests patching document without custom setters
     */
    public function testPatchPropertiesNoSetters(): void
    {
        $document = new class extends Document {
            protected int $id;

            protected string $foo;

            protected int $thing;
        };
        $document->setPatchable('*', true);

        $document->patch(['foo' => 'bar', 'id' => 1], ['asOriginal' => true]);
        $this->assertSame('bar', $document->foo);
        $this->assertSame(1, $document->id);

        $document->patch(['foo' => 'baz', 'id' => 2, 'thing' => 3]);
        $this->assertSame('baz', $document->foo);
        $this->assertSame(2, $document->id);
        $this->assertSame(3, $document->thing);
        $this->assertSame('bar', $document->getOriginal('foo'));
        $this->assertSame(1, $document->getOriginal('id'));
    }

    /**
     * Test that getOriginal() retains falsey values.
     */
    public function testGetOriginal(): void
    {
        $document = new class (['false' => false, 'null' => null, 'zero' => 0, 'empty' => ''], ['markNew' => true], ) extends Document {
            protected bool|string $false;

            protected ?string $null;

            protected int|string $zero;

            protected string $empty;
        };

        $this->assertNull($document->getOriginal('null'));
        $this->assertFalse($document->getOriginal('false'));
        $this->assertSame(0, $document->getOriginal('zero'));
        $this->assertSame('', $document->getOriginal('empty'));

        $document->patch(['false' => 'y', 'null' => 'y', 'zero' => 'y', 'empty' => '']);
        $this->assertNull($document->getOriginal('null'));
        $this->assertFalse($document->getOriginal('false'));
        $this->assertSame(0, $document->getOriginal('zero'));
        $this->assertSame('', $document->getOriginal('empty'));
    }

    /**
     * Test that getOriginal throws an exception for fields without original value
     * when called with second parameter "false"
     */
    public function testGetOriginalFallback(): void
    {
        $document = new class (['foo' => 'foo', 'bar' => 'bar'], ['markNew' => true], ) extends Document {
            protected string $foo;

            protected string $bar;
        };

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot retrieve original value for field `baz`');
        $document->getOriginal('baz', false);
    }

    /**
     * Test extractOriginal()
     */
    public function testExtractOriginal(): void
    {
        $document = new class (['id' => 1, 'title' => 'original', 'body' => 'no', 'null' => null], ['markNew' => true]) extends Document {
            protected int $id;

            protected string $title;

            protected string $body;

            protected ?string $null;

            protected $extra;
        };
        $document->set('body', 'updated body');

        $result = $document->extractOriginal(['id', 'title', 'body', 'null', 'undefined']);
        $expected = [
            'id' => 1,
            'title' => 'original',
            'body' => 'no',
            'null' => null,
        ];
        $this->assertEquals($expected, $result);

        $result = $document->extractOriginalChanged(['id', 'title', 'body', 'null', 'undefined']);
        $expected = [
            'body' => 'no',
        ];
        $this->assertEquals($expected, $result);

        $document->set('null', 'not null');
        $result = $document->extractOriginalChanged(['id', 'title', 'body', 'null', 'undefined']);
        $expected = [
            'null' => null,
            'body' => 'no',
        ];
        $this->assertEquals($expected, $result);
    }

    /**
     * Test that all original values are returned properly
     */
    public function testExtractOriginalValues(): void
    {
        $document = new class (['id' => 1, 'title' => 'original', 'body' => 'no', 'null' => null], ['markNew' => true]) extends Document {
            protected int $id;

            protected string $title;

            protected string $body;

            protected ?string $null;

            protected $extra;
        };
        $document->set('body', 'updated body');

        $result = $document->getOriginalValues();
        $expected = [
            'id' => 1,
            'title' => 'original',
            'body' => 'no',
            'null' => null,
        ];
        $this->assertEquals($expected, $result);
    }

    /**
     * Tests setting a single property using a setter function
     */
    public function testSetOneParamWithSetter(): void
    {
        $document = new class extends Document {
            protected ?string $name {
                set(?string $name) {
                    $this->name = 'Dr. ' . $name;
                }
            }
        };
        $document->set('name', 'Jones');
        $this->assertSame('Dr. Jones', $document->name);
    }

    /**
     * Tests patching document with multiple properties using a setter function
     */
    public function testPatchWithSetter(): void
    {
        $document = new class extends Document {
            protected ?string $name {
                set(?string $name) {
                    $this->name = 'Dr. ' . $name;
                }
            }

            protected ?array $stuff {
                set(?array $stuff) {
                    $this->stuff = ['c', 'd'];
                }
            }
        };

        $document->setPatchable('*', true);
        $document->patch(['name' => 'Jones', 'stuff' => ['a', 'b']]);
        $this->assertSame('Dr. Jones', $document->name);
        $this->assertEquals(['c', 'd'], $document->stuff);
    }

    /**
     * Tests getting properties with no custom getters
     */
    public function testGetNoGetters(): void
    {
        $document = new class (['id' => 1, 'foo' => 'bar']) extends Document {
            protected int $id;

            protected string $foo;
        };
        $this->assertSame(1, $document->get('id'));
        $this->assertSame('bar', $document->get('foo'));
    }

    /**
     * Test that accessing missing property via magic getter throws exception
     */
    public function testMissingPropertyException(): void
    {
        $this->expectException(MissingPropertyException::class);
        $this->expectExceptionMessage('Property `not_present` does not exist for the entity');

        $document = new class (['is_present' => null]) extends Document {
            protected bool $requireFieldPresence = true;
        };
        $document->not_present;
    }

    public function testNoMissingPropertyException(): void
    {
        $document = new Document();
        $this->assertNull($document->get('not_present'));

        $document = new class (['is_present' => null]) extends Document {
            protected ?bool $is_present;
        };
        $this->assertNull($document->get('is_present'));

        $document = new class extends Document {
            protected array $virtual = [
                'bonus',
            ];

            protected $bonus {
                get => 'bonus';
            }
        };
        $this->assertSame('bonus', $document->get('bonus'));
    }

    /**
     * Tests get with custom getter
     */
    public function testGetCustomGetters(): void
    {
        $document = new class extends Document {
            protected $name {
                get => 'Dr. ' . $this->name;
            }
        };
        $document->set('name', 'Jones');
        $this->assertSame('Dr. Jones', $document->get('name'));
    }

    /**
     * Tests get with custom getter
     */
    public function testGetCustomGettersAfterSet(): void
    {
        $document = new class extends Document {
            protected $name {
                get => 'Dr. ' . $this->name;
            }
        };
        $document->set('name', 'Jones');
        $this->assertSame('Dr. Jones', $document->get('name'));

        $document->set('name', 'Mark');
        $this->assertSame('Dr. Mark', $document->get('name'));
    }

    /**
     * Test getting camelcased virtual fields.
     */
    public function testGetCamelCasedProperties(): void
    {
        $document = new class extends Document {
            protected $list_id_name {
                get => 'A name';
            }
        };
        $document->setVirtual(['list_id_name']);
        $this->assertSame('A name', $document->list_id_name);
    }

    /**
     * Test magic property setting with no custom setter
     */
    public function testMagicSet(): void
    {
        $document = new class extends Document {
            protected string $name;
        };
        $document->name = 'Jones';
        $this->assertSame('Jones', $document->name);
        $document->name = 'George';
        $this->assertSame('George', $document->name);
    }

    /**
     * Tests magic set with custom setter function
     */
    public function testMagicSetWithSetter(): void
    {
        $document = new class extends Document {
            protected ?string $name {
                set(?string $name) {
                    $this->name = 'Dr. ' . $name;
                }
            }
        };
        $document->name = 'Jones';
        $this->assertSame('Dr. Jones', $document->name);
    }

    /**
     * Tests magic set with custom setter function using a Title cased property
     */
    public function testMagicSetWithSetterTitleCase(): void
    {
        $document = new class extends Document {
            protected ?string $Name {
                set(?string $name) {
                    $this->Name = 'Dr. ' . $name;
                }
            }
        };
        $document->Name = 'Jones';
        $this->assertSame('Dr. Jones', $document->Name);
    }

    /**
     * Tests the magic getter with a custom getter function
     */
    public function testMagicGetWithGetter(): void
    {
        $document = new class extends Document {
            protected $name {
                get => 'Dr. ' . $this->name;
            }
        };
        $document->set('name', 'Jones');
        $this->assertSame('Dr. Jones', $document->name);
    }

    /**
     * Tests magic get with custom getter function using a Title cased property
     */
    public function testMagicGetWithGetterTitleCase(): void
    {
        $document = new class extends Document {
            protected $Name {
                get => 'Dr. ' . $this->Name;
            }
        };
        $document->set('Name', 'Jones');
        $this->assertSame('Dr. Jones', $document->Name);
    }

    /**
     * Test indirectly modifying internal properties
     */
    public function testIndirectModificationFailure(): void
    {
        $document = new class extends Document {
            protected array $things;
        };
        $document->things = ['a', 'b'];
        $document->things[] = 'c';
        $this->assertEquals(['a', 'b'], $document->things);

        $document->things = array_merge($document->things, ['c']);
        $this->assertEquals(['a', 'b', 'c'], $document->things);
    }

    /**
     * Tests has() method
     */
    public function testHas(): void
    {
        $document = new class (['id' => 1]) extends Document {
            protected $id;

            protected $name;

            protected $foo;

            protected ?string $typed;
        };
        $document->name = 'Juan';
        $document->foo = null;
        $this->assertTrue($document->has('id'));
        $this->assertTrue($document->has('name'));
        $this->assertTrue($document->has('foo'));
        $this->assertFalse($document->has('typed'));
        $this->assertFalse($document->has('last_name'));

        $document->typed = null;
        $this->assertTrue($document->has('typed'));

        $this->assertTrue($document->has(['id']));
        $this->assertTrue($document->has(['id', 'name']));
        $this->assertTrue($document->has(['id', 'foo']));
        $this->assertFalse($document->has(['id', 'nope']));
    }

    /**
     * Tests unset one property at a time
     */
    public function testUnset(): void
    {
        $document = new class (['id' => 1, 'name' => 'bar']) extends Document {
            protected int $id;

            protected string $name = 'admad';
        };
        $document->unset('id');
        $this->assertFalse($document->has('id'));
        $this->assertTrue($document->has('name'));
        $document->unset('name');
        $this->assertFalse($document->has('name'));

        $this->assertSame([], $document->toArray());
    }

    /**
     * Unsetting a property should not mark it as dirty.
     */
    public function testUnsetMakesClean(): void
    {
        $document = new class (['id' => 1, 'name' => 'bar']) extends Document {
            protected $id;

            protected $name;
        };
        $this->assertTrue($document->isDirty('name'));
        $document->unset('name');
        $this->assertFalse($document->isDirty('name'), 'Removed properties are not dirty.');
    }

    /**
     * Tests the magic __isset() method
     */
    public function testMagicIsset(): void
    {
        $document = new class (['id' => 1, 'name' => 'Juan', 'foo' => null]) extends Document {
            protected int $id;

            protected string $name;

            protected ?string $foo;
        };
        $this->assertTrue(isset($document->id));
        $this->assertTrue(isset($document->name));
        $this->assertFalse(isset($document->foo));
        $this->assertFalse(isset($document->thing));
    }

    /**
     * Tests isset with array access
     */
    public function testIssetArrayPatchable(): void
    {
        $document = new class (['id' => 1, 'name' => 'Juan', 'foo' => null]) extends Document {
            protected int $id;

            protected string $name;

            protected ?string $foo;
        };
        $this->assertArrayHasKey('id', $document);
        $this->assertArrayHasKey('name', $document);
        $this->assertArrayNotHasKey('foo', $document);
    }

    /**
     * Tests serializing a document as JSON
     */
    public function testJsonSerialize(): void
    {
        $data = ['name' => 'James', 'age' => 20, 'phones' => ['123', '457']];
        $document = new class ($data) extends Document {
            protected string $name;

            protected int $age;

            protected array $phones;
        };
        $this->assertEquals(json_encode($data), json_encode($document));
    }

    /**
     * Tests serializing a document as PHP
     */
    public function testPhpSerialize(): void
    {
        $data = ['username' => 'james', 'password' => 'mypass', 'articles' => ['123', '457']];
        $document = new DocumentWithProps($data);
        $copy = unserialize(serialize($document));
        $this->assertInstanceOf(Document::class, $copy);
        $this->assertEquals($data, $copy->toArray());
    }

    /**
     * Tests the typed `ObjectId $_id` of `DocumentWithProps`: nullable vs
     * uninitialized `has()` semantics, dirty tracking, and hydration with
     * `useSetters => false`.
     */
    public function testDocumentWithPropsTypedId(): void
    {
        $id = new ObjectId();
        $document = new DocumentWithProps(
            ['_id' => $id, 'name' => 'James', 'username' => null],
            ['useSetters' => false, 'markClean' => true, 'markNew' => false],
        );

        $this->assertTrue($document->has('_id'));
        $this->assertSame($id, $document->get('_id'));
        $this->assertFalse($document->isNew());
        $this->assertFalse($document->isDirty());

        // Nullable props are present once assigned, even with null ...
        $this->assertTrue($document->has('username'));
        // ... while never-assigned props are absent, even when nullable.
        $this->assertFalse($document->has('password'));
        $this->assertFalse($document->has('articles'));

        $document->set('password', null);
        $this->assertTrue($document->has('password'));
        $this->assertTrue($document->isDirty('password'));

        $document->set('name', 'Mark');
        $this->assertSame($id, $document->getOriginal('_id'));
        $this->assertSame('James', $document->getOriginal('name'));
    }

    /**
     * Tests that jsonSerialize is called recursively for contained documents.
     *
     * `Document::jsonSerialize()` delegates to `toArray()`, so the mock
     * targets `toArray()` instead of `jsonSerialize()`.
     */
    public function testJsonSerializeRecursive(): void
    {
        $phone = $this->getMockBuilder(Document::class)
            ->onlyMethods(['toArray'])
            ->getMock();
        $phone->expects($this->exactly(2))->method('toArray')->willReturn(['something']);
        $data = ['name' => 'James', 'age' => 20, 'phone' => $phone];
        $document = new class ($data) extends Document {
            protected string $name;

            protected int $age;

            protected Document $phone;
        };
        $expected = ['name' => 'James', 'age' => 20, 'phone' => ['something']];
        $this->assertEquals($expected, $document->toArray());
        $this->assertEquals(json_encode($expected), json_encode($document));
    }

    /**
     * Tests the extract method
     */
    public function testExtract(): void
    {
        $document = new class (['id' => 1, 'title' => 'Foo', 'author_id' => 3]) extends Document {
            protected int $id;

            protected string $title;

            protected int $author_id;
        };
        $expected = ['author_id' => 3, 'title' => 'Foo'];
        $this->assertEquals($expected, $document->extract(['author_id', 'title']));

        $expected = ['id' => 1];
        $this->assertEquals($expected, $document->extract(['id']));

        $expected = [];
        $this->assertEquals($expected, $document->extract([]));

        $expected = ['craziness' => null];
        $document = new Document();
        $this->assertEquals($expected, $document->extract(['craziness']));
    }

    public function testExtractNonExistent(): void
    {
        $document = new class extends Document {};
        $this->assertSame(['craziness' => null], $document->extract(['craziness']));
    }

    /**
     * Tests isDirty() method on a newly created object
     */
    public function testIsDirty(): void
    {
        $document = new class (['id' => 1, 'title' => 'Foo', 'author_id' => 3]) extends Document {
            protected int $id;

            protected string $title;

            protected int $author_id;

            protected ?bool $is_approved = null;
        };
        $this->assertTrue($document->isDirty('id'));
        $this->assertTrue($document->isDirty('title'));
        $this->assertTrue($document->isDirty('author_id'));
        $this->assertFalse($document->isDirty('is_approved'));

        $this->assertTrue($document->isDirty());

        $document->setDirty('id', false);
        $this->assertFalse($document->isDirty('id'));
        $this->assertTrue($document->isDirty('title'));

        $document->setDirty('title', false);
        $this->assertFalse($document->isDirty('title'));
        $this->assertTrue($document->isDirty(), 'should be dirty, one field left');

        $document->setDirty('author_id', false);
        $this->assertFalse($document->isDirty(), 'all fields are clean.');

        $document->is_approved = true;
        $this->assertTrue($document->isDirty('is_approved'));

        $document2 = new class (['id' => 1, 'title' => 'Foo'], ['markClean' => true]) extends Document {
            protected int $id;

            protected string $title;

            protected ?bool $is_approved = null;
        };
        $this->assertFalse($document2->isDirty());
        $this->assertFalse($document2->isDirty('title'));

        $document2->is_approved = true;
        $this->assertTrue($document2->isDirty('is_approved'));

        $this->assertTrue($document2->isDirty());

        $document2->title = 'bar';
        $this->assertTrue($document2->isDirty('title'));

        $document = new Document(['title' => 'foo']);
        $this->assertTrue($document->isDirty('title'));
    }

    /**
     * Test setDirty().
     */
    public function testSetDirty(): void
    {
        $document = new class (['id' => 1, 'title' => 'Foo', 'author_id' => 3], ['markClean' => true]) extends Document {
            protected int $id;

            protected string $title;

            protected int $author_id;
        };

        $this->assertFalse($document->isDirty());
        $this->assertSame($document, $document->setDirty('title'));
        $this->assertSame($document, $document->setDirty('id', false));

        $document->setErrors(['title' => ['badness']]);
        $document->setDirty('title', true);
        $this->assertEmpty($document->getErrors(), 'Making a field dirty clears errors.');
    }

    /**
     * Tests dirty() when altering properties values and adding new ones
     */
    public function testDirtyChangingProperties(): void
    {
        $document = new class (['title' => 'Foo']) extends Document {
            protected string $title;

            protected string $something;
        };

        $document->setDirty('title', false);
        $this->assertFalse($document->isDirty('title'));

        $document->set('title', 'Foo');
        $this->assertFalse($document->isDirty('title'));

        $document->set('title', 'Bar');
        $this->assertTrue($document->isDirty('title'));

        $document->set('something', 'else');
        $this->assertTrue($document->isDirty('something'));
    }

    /**
     * Tests extract only dirty properties
     */
    public function testExtractDirty(): void
    {
        $document = new class (['id' => 1, 'title' => 'Foo', 'author_id' => 3]) extends Document {
            protected $id;

            protected $title;

            protected $author_id;
        };
        $document->setDirty('id', false);
        $document->setDirty('title', false);

        $expected = ['author_id' => 3];
        $result = $document->extract(['id', 'title', 'author_id'], true);
        $this->assertEquals($expected, $result);
    }

    /**
     * Tests the getDirty method
     */
    public function testGetDirty(): void
    {
        $document = new class (['id' => 1, 'title' => 'Foo', 'author_id' => 3]) extends Document {
            protected $id;

            protected $title;

            protected $author_id;
        };

        $expected = [
            'id',
            'title',
            'author_id',
        ];
        $this->assertSame($expected, $document->getDirty());
    }

    /**
     * Tests the clean method
     */
    public function testClean(): void
    {
        $document = new class (['id' => 1, 'title' => 'Foo', 'author_id' => 3]) extends Document {
            protected $id;

            protected $title;

            protected $author_id;
        };
        $this->assertTrue($document->isDirty('id'));
        $this->assertTrue($document->isDirty('title'));
        $this->assertTrue($document->isDirty('author_id'));

        $document->clean();
        $this->assertFalse($document->isDirty('id'));
        $this->assertFalse($document->isDirty('title'));
        $this->assertFalse($document->isDirty('author_id'));
    }

    /**
     * Tests the isNew method
     */
    public function testIsNew(): void
    {
        $document = new class (['id' => 1, 'title' => 'Foo', 'author_id' => 3]) extends Document {
            protected $id;

            protected $title;

            protected $author_id;
        };
        $this->assertTrue($document->isNew());

        $document->setNew(true);
        $this->assertTrue($document->isNew());

        $document->setNew(false);
        $this->assertFalse($document->isNew());
    }

    /**
     * Tests the constructor when passing the markClean option
     */
    public function testConstructorWithClean(): void
    {
        $mock = Mockery::mock(Document::class)->makePartial();
        $mock->shouldReceive('clean')->never();
        $mock->__construct();

        $document = new class extends Document {
            protected $id;
        };

        $mock = Mockery::mock($document::class)->makePartial();
        $mock->shouldReceive('clean')->once();
        $mock->__construct([], ['markClean' => true]);

        $mock = Mockery::mock($document::class)->makePartial();
        $mock->shouldReceive('clean')->once();
        $mock->__construct(['id' => 1], ['markClean' => true]);
    }

    /**
     * Tests the constructor when passing the markClean option
     */
    public function testConstructorWithMarkNew(): void
    {
        $mock = Mockery::mock(Document::class)->makePartial();
        $mock->shouldReceive('setNew')->never();
        $mock->__construct();

        $mock = Mockery::mock(Document::class)->makePartial();
        $mock->shouldReceive('setNew')->once();
        $mock->__construct([], ['markNew' => true]);
    }

    public function testConstructorWithDynamicField(): void
    {
        $document = new Document(['foo' => 'bar']);
        $this->assertSame('bar', $document->foo);
    }

    /**
     * Test toArray method.
     */
    public function testToArray(): void
    {
        $data = ['name' => 'James', 'age' => 20, 'phones' => ['123', '457']];
        $document = new class ($data) extends Document {
            protected $name;

            protected $age;

            protected $phones;
        };

        $this->assertEquals($data, $document->toArray());
    }

    /**
     * Test toArray recursive.
     */
    public function testToArrayRecursive(): void
    {
        $data = ['id' => 1, 'name' => 'James', 'age' => 20, 'phones' => ['123', '457']];
        $user = new class ($data) extends Document {
            protected $id;

            protected $name;

            protected $age;

            protected $phones;

            protected $comments;

            protected $profile;
        };
        $comments = [
            new class (['user_id' => 1, 'body' => 'Comment 1']) extends Document {
            protected $user_id;

            protected $body;
            },
            new class (['user_id' => 1, 'body' => 'Comment 2']) extends Document {
            protected $user_id;

            protected $body;
            },
        ];
        $user->comments = $comments;
        $user->profile = new class (['email' => 'mark@example.com']) extends Document {
            protected $email;
        };

        $expected = [
            'id' => 1,
            'name' => 'James',
            'age' => 20,
            'phones' => ['123', '457'],
            'profile' => ['email' => 'mark@example.com'],
            'comments' => [
                ['user_id' => 1, 'body' => 'Comment 1'],
                ['user_id' => 1, 'body' => 'Comment 2'],
            ],
        ];
        $this->assertEquals($expected, $user->toArray());
    }

    /**
     * Tests that a document with documents and other misc types can be properly toArray'd
     */
    public function testToArrayMixed(): void
    {
        $test = new class (['id' => 1, 'foo' => [new class (['hi' => 'test']) extends Document {
            protected $hi;
        },
            'notentity' => 1,
        ],
        ]) extends Document {
            protected $id;

            protected $foo;
        };
        $expected = [
            'id' => 1,
            'foo' => [
                ['hi' => 'test'],
                'notentity' => 1,
            ],
        ];
        $this->assertEquals($expected, $test->toArray());
    }

    /**
     * Test that get accessors are called when converting to arrays.
     */
    public function testToArrayWithPatchable(): void
    {
        $document = new class extends Document {
            protected $name {
                get => 'Mr. ' . $this->name;
            }

            protected $email;
        };
        $document->setPatchable('*', true);
        $document->patch(['name' => 'Mark', 'email' => 'mark@example.com']);

        $expected = ['name' => 'Mr. Mark', 'email' => 'mark@example.com'];
        $this->assertEquals($expected, $document->toArray());
    }

    /**
     * Test that toArray respects hidden properties.
     */
    public function testToArrayHiddenProperties(): void
    {
        $data = ['secret' => 'sauce', 'name' => 'mark', 'id' => 1];
        $document = new class ($data) extends Document {
            protected $secret;

            protected $name;

            protected $id;
        };
        $document->setHidden(['secret']);
        $this->assertEquals(['name' => 'mark', 'id' => 1], $document->toArray());
    }

    /**
     * Tests setting hidden properties.
     */
    public function testSetHidden(): void
    {
        $data = ['secret' => 'sauce', 'name' => 'mark', 'id' => 1];
        $document = new class ($data) extends Document {
            protected $secret;

            protected $name;

            protected $id;
        };
        $document->setHidden(['secret']);

        $result = $document->getHidden();
        $this->assertSame(['secret'], $result);

        $document->setHidden(['name']);

        $result = $document->getHidden();
        $this->assertSame(['name'], $result);
    }

    /**
     * Tests setting hidden properties with merging.
     */
    public function testSetHiddenWithMerge(): void
    {
        $data = ['secret' => 'sauce', 'name' => 'mark', 'id' => 1];
        $document = new class ($data) extends Document {
            protected $secret;

            protected $name;

            protected $id;
        };
        $document->setHidden(['secret'], true);

        $result = $document->getHidden();
        $this->assertSame(['secret'], $result);

        $document->setHidden(['name'], true);

        $result = $document->getHidden();
        $this->assertSame(['secret', 'name'], $result);

        $document->setHidden(['name'], true);
        $result = $document->getHidden();
        $this->assertSame(['secret', 'name'], $result);
    }

    /**
     * Test toArray includes 'virtual' properties.
     */
    public function testToArrayVirtualProperties(): void
    {
        $document = new class extends Document {
            protected $name {
                get => 'Jose';
            }

            protected $email;
        };
        $document->setPatchable('*', true);
        $document->patch(['email' => 'mark@example.com']);

        $document->setVirtual(['name']);

        $expected = ['name' => 'Jose', 'email' => 'mark@example.com'];
        $this->assertEquals($expected, $document->toArray());

        $this->assertEquals(['name'], $document->getVirtual());

        $document->setHidden(['name']);
        $expected = ['email' => 'mark@example.com'];
        $this->assertEquals($expected, $document->toArray());
        $this->assertEquals(['name'], $document->getHidden());
    }

    /**
     * Tests the getVisible() method
     */
    public function testGetVisible(): void
    {
        $document = new class extends Document {
            protected $foo;

            protected $bar;
        };
        $document->foo = 'foo';
        $document->bar = 'bar';

        $expected = $document->getVisible();
        $this->assertSame(['foo', 'bar'], $expected);
    }

    /**
     * Tests setting virtual properties with merging.
     */
    public function testSetVirtualWithMerge(): void
    {
        $data = ['virt' => 'sauce', 'name' => 'mark', 'id' => 1];
        $document = new class ($data) extends Document {
            protected $virt;

            protected $name;

            protected $id;
        };
        $document->setVirtual(['virt']);

        $result = $document->getVirtual();
        $this->assertSame(['virt'], $result);

        $document->setVirtual(['name'], true);

        $result = $document->getVirtual();
        $this->assertSame(['virt', 'name'], $result);

        $document->setVirtual(['name'], true);
        $result = $document->getVirtual();
        $this->assertSame(['virt', 'name'], $result);
    }

    /**
     * Tests error getters and setters
     */
    public function testGetErrorAndSetError(): void
    {
        $document = new Document();
        $this->assertEmpty($document->getErrors());

        $document->setError('foo', 'bar');
        $this->assertEquals(['bar'], $document->getError('foo'));

        $expected = [
            'foo' => ['bar'],
        ];
        $result = $document->getErrors();
        $this->assertEquals($expected, $result);

        $indexedErrors = [2 => ['foo' => 'bar']];
        $document = new Document();
        $document->setError('indexes', $indexedErrors);

        $expectedIndexed = [
            'indexes' => ['2' => ['foo' => 'bar']],
        ];
        $result = $document->getErrors();
        $this->assertEquals($expectedIndexed, $result);
    }

    /**
     * Tests reading errors from nested validator
     */
    public function testGetErrorNested(): void
    {
        $document = new Document();
        $document->setError('options', ['subpages' => ['_empty' => 'required']]);
        // $this->assertEquals($expected, $document->getError('options'));

        $expected = ['_empty' => 'required'];
        $this->assertEquals($expected, $document->getError('options.subpages'));
    }

    /**
     * Tests that it is possible to get errors for nested documents
     */
    public function testErrorsDeep(): void
    {
        $user = new Document();
        $owner = new Document();
        $author = new class (['foo' => 'bar', 'thing' => 'baz', 'user' => $user, 'owner' => $owner]) extends Document {
            protected $foo;

            protected $thing;

            protected $user;

            protected $owner;

            protected $multiple;
        };
        $author->setError('thing', ['this is a mistake']);

        $user->setErrors(['a' => ['error1'], 'b' => ['error2']]);
        $owner->setErrors(['c' => ['error3'], 'd' => ['error4']]);

        $expected = ['a' => ['error1'], 'b' => ['error2']];
        $this->assertEquals($expected, $author->getError('user'));

        $expected = ['c' => ['error3'], 'd' => ['error4']];
        $this->assertEquals($expected, $author->getError('owner'));

        $author->set('multiple', [$user, $owner]);
        $expected = [
            ['a' => ['error1'], 'b' => ['error2']],
            ['c' => ['error3'], 'd' => ['error4']],
        ];
        $this->assertEquals($expected, $author->getError('multiple'));

        $expected = [
            'thing' => $author->getError('thing'),
            'user' => $author->getError('user'),
            'owner' => $author->getError('owner'),
            'multiple' => $author->getError('multiple'),
        ];
        $this->assertEquals($expected, $author->getErrors());
    }

    /**
     * Tests that check if hasErrors() works
     */
    public function testHasErrors(): void
    {
        $document = new class extends Document {
            protected $nested;
        };
        $hasErrors = $document->hasErrors();
        $this->assertFalse($hasErrors);

        $nestedDocument = new class extends Document {
            protected $description;
        };
        $document->patch(['nested' => $nestedDocument]);
        $hasErrors = $document->hasErrors();
        $this->assertFalse($hasErrors);

        $nestedDocument->setError('description', 'oops');
        $hasErrors = $document->hasErrors();
        $this->assertTrue($hasErrors);

        $hasErrors = $document->hasErrors(false);
        $this->assertFalse($hasErrors);

        $document->clean();
        $hasErrors = $document->hasErrors();
        $this->assertTrue($hasErrors);
        $hasErrors = $document->hasErrors(false);
        $this->assertFalse($hasErrors);

        $nestedDocument->clean();
        $hasErrors = $document->hasErrors();
        $this->assertFalse($hasErrors);

        $document->setError('foo', []);
        $this->assertFalse($document->hasErrors());
    }

    /**
     * Test that errors can be read with a path.
     */
    public function testErrorPathReading(): void
    {
        $assoc = new Document();
        $assoc2 = new Document();
        $document = new class (['field' => 'value', 'one' => $assoc, 'many' => [$assoc2]]) extends Document {
            protected $field;

            protected $one;

            protected $many;
        };
        $document->setError('wrong', 'Bad stuff');

        $assoc->setError('nope', 'Terrible things');
        $assoc2->setError('nope', 'Terrible things');

        $this->assertEquals(['Bad stuff'], $document->getError('wrong'));
        $this->assertEquals(['Terrible things'], $document->getError('many.0.nope'));
        $this->assertEquals(['Terrible things'], $document->getError('one.nope'));
        $this->assertEquals(['nope' => ['Terrible things']], $document->getError('one'));
        $this->assertEquals([0 => ['nope' => ['Terrible things']]], $document->getError('many'));
        $this->assertEquals(['nope' => ['Terrible things']], $document->getError('many.0'));

        $this->assertEquals([], $document->getError('many.0.mistake'));
        $this->assertEquals([], $document->getError('one.mistake'));
        $this->assertEquals([], $document->getError('one.1.mistake'));
        $this->assertEquals([], $document->getError('many.1.nope'));
    }

    /**
     * Tests that changing the value of a property will remove errors
     * stored for it
     */
    public function testDirtyRemovesError(): void
    {
        $document = new class ((['a' => 'b'])) extends Document {
            protected $a;
        };
        $document->setError('a', 'is not good');
        $document->set('a', 'c');
        $this->assertEmpty($document->getError('a'));

        $document->setError('a', 'is not good');
        $document->setDirty('a', true);
        $this->assertEmpty($document->getError('a'));
    }

    /**
     * Tests that marking a document as clean will remove errors too
     */
    public function testCleanRemovesErrors(): void
    {
        $document = new class ((['a' => 'b'])) extends Document {
            protected $a;
        };
        $document->setError('a', 'is not good');
        $document->clean();
        $this->assertEmpty($document->getErrors());
    }

    /**
     * Tests getPatchable() method
     */
    public function testGetPatchable(): void
    {
        $document = new Document();
        $document->setPatchable('*', false);
        $document->setPatchable('bar', true);

        $accessible = $document->getPatchable();
        $expected = [
            '*' => false,
            'bar' => true,
        ];
        $this->assertSame($expected, $accessible);
    }

    /**
     * Tests isPatchable() and setPatchable() methods
     */
    public function testIsPatchable(): void
    {
        $document = new Document();
        $document->setPatchable('*', false);
        $this->assertFalse($document->isPatchable('foo'));
        $this->assertFalse($document->isPatchable('bar'));

        $this->assertSame($document, $document->setPatchable('foo', true));
        $this->assertTrue($document->isPatchable('foo'));
        $this->assertFalse($document->isPatchable('bar'));

        $this->assertSame($document, $document->setPatchable('bar', true));
        $this->assertTrue($document->isPatchable('foo'));
        $this->assertTrue($document->isPatchable('bar'));

        $this->assertSame($document, $document->setPatchable('foo', false));
        $this->assertFalse($document->isPatchable('foo'));
        $this->assertTrue($document->isPatchable('bar'));

        $this->assertSame($document, $document->setPatchable('bar', false));
        $this->assertFalse($document->isPatchable('foo'));
        $this->assertFalse($document->isPatchable('bar'));
    }

    /**
     * Tests that an array can be used to set
     */
    public function testPatchableAsArray(): void
    {
        $document = new Document();
        $document->setPatchable(['foo', 'bar', 'baz'], true);
        $this->assertTrue($document->isPatchable('foo'));
        $this->assertTrue($document->isPatchable('bar'));
        $this->assertTrue($document->isPatchable('baz'));

        $document->setPatchable('foo', false);
        $this->assertFalse($document->isPatchable('foo'));
        $this->assertTrue($document->isPatchable('bar'));
        $this->assertTrue($document->isPatchable('baz'));

        $document->setPatchable(['foo', 'bar', 'baz'], false);
        $this->assertFalse($document->isPatchable('foo'));
        $this->assertFalse($document->isPatchable('bar'));
        $this->assertFalse($document->isPatchable('baz'));
    }

    /**
     * Tests that a wildcard can be used for setting accessible properties
     */
    public function testPatchableWildcard(): void
    {
        $document = new Document();
        $document->setPatchable(['foo', 'bar', 'baz'], true);
        $this->assertTrue($document->isPatchable('foo'));
        $this->assertTrue($document->isPatchable('bar'));
        $this->assertTrue($document->isPatchable('baz'));

        $document->setPatchable('*', false);
        $this->assertFalse($document->isPatchable('foo'));
        $this->assertFalse($document->isPatchable('bar'));
        $this->assertFalse($document->isPatchable('baz'));
        $this->assertFalse($document->isPatchable('newOne'));

        $document->setPatchable('*', true);
        $this->assertTrue($document->isPatchable('foo'));
        $this->assertTrue($document->isPatchable('bar'));
        $this->assertTrue($document->isPatchable('baz'));
        $this->assertTrue($document->isPatchable('newOne2'));
    }

    /**
     * Tests that only accessible properties can be set
     */
    public function testSetWithPatchable(): void
    {
        $document = new class (['foo' => 1, 'bar' => 2]) extends Document {
            protected $foo;

            protected $bar;
        };
        $options = ['guard' => true];
        $document->setPatchable('*', false);
        $document->setPatchable('foo', true);
        $document->set('bar', 3, $options);
        $document->set('foo', 4, $options);
        $this->assertSame(2, $document->get('bar'));
        $this->assertSame(4, $document->get('foo'));

        $document->setPatchable('bar', true);
        $document->set('bar', 3, $options);
        $this->assertSame(3, $document->get('bar'));
    }

    /**
     * Tests that only accessible properties can be set
     */
    public function testSetWithPatchableWithArray(): void
    {
        $document = new class (['foo' => 1, 'bar' => 2]) extends Document {
            protected $foo;

            protected $bar;
        };
        $options = ['guard' => true];
        $document->setPatchable('*', false);
        $document->setPatchable('foo', true);
        $document->patch(['bar' => 3, 'foo' => 4], $options);
        $this->assertSame(2, $document->get('bar'));
        $this->assertSame(4, $document->get('foo'));

        $document->setPatchable('bar', true);
        $document->patch(['bar' => 3, 'foo' => 5], $options);
        $this->assertSame(3, $document->get('bar'));
        $this->assertSame(5, $document->get('foo'));
    }

    /**
     * Test that accessible() and single property setting works.
     */
    public function testSetWithPatchableSingleProperty(): void
    {
        $document = new class (['foo' => 1, 'bar' => 2]) extends Document {
            protected $foo;

            protected $bar;

            protected $title;

            protected $body;
        };
        $document->setPatchable('*', false);
        $document->setPatchable('title', true);

        $document->patch(['title' => 'test', 'body' => 'Nope']);
        $this->assertSame('test', $document->title);
        $this->assertNull($document->body);

        $document->body = 'Yep';
        $this->assertSame('Yep', $document->body, 'Single set should bypass guards.');

        $document->set('body', 'Yes');
        $this->assertSame('Yes', $document->body, 'Single set should bypass guards.');
    }

    /**
     * Tests __debugInfo
     */
    public function testDebugInfo(): void
    {
        $document = new class (['foo' => 'bar'], ['markClean' => true]) extends Document {
            protected $foo;

            protected $somethingElse;

            protected $baz {
                get => 'baz';
            }
        };
        $document->somethingElse = 'value';
        $document->setPatchable('id', false);
        $document->setPatchable('name', true);
        $document->setVirtual(['baz']);
        $document->setDirty('foo', true);
        $document->setError('foo', ['An error']);
        $document->setInvalidField('foo', 'a value');
        $document->setSource('foos');

        $result = $document->__debugInfo();
        $expected = [
            'foo' => 'bar',
            'somethingElse' => 'value',
            'baz' => 'baz',
            '[new]' => true,
            '[patchable]' => ['*' => true, 'id' => false, 'name' => true],
            '[dirty]' => ['somethingElse' => true, 'foo' => true],
            '[original]' => [],
            '[originalFields]' => ['foo'],
            '[virtual]' => ['baz'],
            '[hasErrors]' => true,
            '[errors]' => ['foo' => ['An error']],
            '[invalid]' => ['foo' => 'a value'],
            '[repository]' => 'foos',
        ];
        $this->assertSame($expected, $result);
    }

    /**
     * Test the source getter
     */
    public function testGetAndSetSource(): void
    {
        $document = new Document();
        $this->assertSame('', $document->getSource());
        $document->setSource('foos');
        $this->assertSame('foos', $document->getSource());
    }

    /**
     * Provides empty values
     *
     * @return array
     */
    public function emptyNamesProvider(): array
    {
        return [[''], [null]];
    }

    /**
     * Tests that trying to get an empty property name throws exception
     */
    public function testEmptyProperties(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $document = new Document();
        $document->get('');
    }

    /**
     * Provides empty values
     */
    public function testIsDirtyFromClone(): void
    {
        $document = new class (['a' => 1, 'b' => 2], ['markNew' => false, 'markClean' => true], ) extends Document {
            protected $a;

            protected $b;
        };

        $this->assertFalse($document->isNew());
        $this->assertFalse($document->isDirty());

        $cloned = clone $document;
        $cloned->setNew(true);

        $this->assertTrue($cloned->isDirty());
        $this->assertTrue($cloned->isDirty('a'));
        $this->assertTrue($cloned->isDirty('b'));
    }

    /**
     * Tests getInvalid and setInvalid
     */
    public function testGetSetInvalid(): void
    {
        $document = new Document();
        $return = $document->setInvalid([
            'title' => 'albert',
            'body' => 'einstein',
        ]);
        $this->assertSame($document, $return);
        $this->assertSame([
            'title' => 'albert',
            'body' => 'einstein',
        ], $document->getInvalid());

        $set = $document->setInvalid([
            'title' => 'nikola',
            'body' => 'tesla',
        ]);
        $this->assertSame([
            'title' => 'albert',
            'body' => 'einstein',
        ], $set->getInvalid());

        $overwrite = $document->setInvalid([
            'title' => 'nikola',
            'body' => 'tesla',
        ], true);
        $this->assertSame($document, $overwrite);
        $this->assertSame([
            'title' => 'nikola',
            'body' => 'tesla',
        ], $document->getInvalid());
    }

    /**
     * Tests getInvalidField
     */
    public function testGetSetInvalidField(): void
    {
        $document = new Document();
        $return = $document->setInvalidField('title', 'albert');
        $this->assertSame($document, $return);
        $this->assertSame('albert', $document->getInvalidField('title'));

        $overwrite = $document->setInvalidField('title', 'nikola');
        $this->assertSame($document, $overwrite);
        $this->assertSame('nikola', $document->getInvalidField('title'));
    }

    /**
     * Tests getInvalidFieldNull
     */
    public function testGetInvalidFieldNull(): void
    {
        $document = new Document();
        $this->assertNull($document->getInvalidField('foo'));
    }

    /**
     * Test hasValue()
     */
    public function testHasValue(): void
    {
        $document = new class (['array' => ['foo' => 'bar'], 'emptyArray' => [], 'object' => new stdClass(), 'string' => 'string', 'stringZero' => '0', 'emptyString' => '', 'intZero' => 0, 'intNotZero' => 1, 'floatZero' => 0.0, 'floatNonZero' => 1.5, 'null' => null, 'true' => true, 'false' => false]) extends Document {
            protected $array;

            protected $emptyArray;

            protected $object;

            protected $string;

            protected $stringZero;

            protected $emptyString;

            protected $intZero;

            protected $intNotZero;

            protected $floatZero;

            protected $floatNonZero;

            protected $null;
        };

        $this->assertTrue($document->hasValue('array'));
        $this->assertFalse($document->hasValue('emptyArray'));
        $this->assertTrue($document->hasValue('object'));
        $this->assertTrue($document->hasValue('string'));
        $this->assertTrue($document->hasValue('stringZero'));
        $this->assertFalse($document->hasValue('emptyString'));
        $this->assertTrue($document->hasValue('intZero'));
        $this->assertTrue($document->hasValue('intNotZero'));
        $this->assertTrue($document->hasValue('floatZero'));
        $this->assertTrue($document->hasValue('floatNonZero'));
        $this->assertFalse($document->hasValue('null'));
        $this->assertTrue($document->hasValue('true'));
        $this->assertTrue($document->hasValue('false'));
    }

    /**
     * Test isOriginalField()
     */
    public function testIsOriginalField(): void
    {
        $document = new class (['foo' => null]) extends Document {
            protected $foo;
        };
        $return = $document->isOriginalField('foo');
        $this->assertSame(true, $return);

        $document = new class extends Document {
            protected $foo;
        };
        $document->set('foo', null);

        $return = $document->isOriginalField('foo');
        $this->assertSame(false, $return);

        $return = $document->isOriginalField('bar');
        $this->assertSame(false, $return);
    }

    /**
     * Test getOriginalFields()
     */
    public function testGetOriginalFields(): void
    {
        $document = new class (['foo' => 'foo', 'bar' => 'bar']) extends Document {
            protected $foo;

            protected $bar;

            protected $baz;
        };
        $document->set('baz', 'baz');

        $return = $document->getOriginalFields();
        $this->assertEquals(['foo', 'bar'], $return);

        $document = new class extends Document {
            protected $foo;

            protected $bar;

            protected $baz;
        };
        $document->set('foo', 'foo');
        $document->set('bar', 'bar');
        $document->set('baz', 'baz');

        $return = $document->getOriginalFields();
        $this->assertEquals([], $return);
    }

    /**
     * Test setOriginalField() inside EntityInterface::setDirty()
     */
    public function testSetOriginalFieldInSetDirty(): void
    {
        $document = new class extends Document {
            protected $foo;
        };
        $document->set('foo', 'bar');

        $return = $document->isOriginalField('foo');
        $this->assertSame(false, $return);

        $document->setDirty('foo', false);

        $return = $document->isOriginalField('foo');
        $this->assertSame(true, $return);
    }

    /**
     * Test setOriginalField() inside EntityInterface::clean()
     */
    public function testSetOriginalFieldInClean(): void
    {
        $document = new class extends Document {
            protected $foo;
        };
        $document->set('foo', 'bar');

        $return = $document->isOriginalField('foo');
        $this->assertSame(false, $return);

        $document->clean();

        $return = $document->isOriginalField('foo');
        $this->assertSame(true, $return);
    }

    /**
     * Test infinite recursion in getErrors and hasErrors
     * See https://github.com/cakephp/cakephp/issues/17318
     */
    public function testGetErrorsRecursionError(): void
    {
        $document = new class extends Document {
            protected $child;
        };
        $secondDocument = new class extends Document {
            protected $parent;
        };

        $document->set('child', $secondDocument);
        $secondDocument->set('parent', $document);

        $expectedErrors = ['name' => ['_required' => 'Must be present.']];
        $secondDocument->setErrors($expectedErrors);

        $this->assertEquals(['child' => $expectedErrors], $document->getErrors());
    }

    /**
     * Test infinite recursion in getErrors and hasErrors
     * See https://github.com/cakephp/cakephp/issues/17318
     */
    public function testHasErrorsRecursionError(): void
    {
        $document = new class extends Document {
            protected $child;
        };
        $secondDocument = new class extends Document {
            protected $parent;
        };

        $document->set('child', $secondDocument);
        $secondDocument->set('parent', $document);

        $this->assertFalse($document->hasErrors());
    }

    /**
     * Tests that `Document::getReflectionProperty()` blocks the document
     * infrastructure properties (`embeddedParent`, `readOnly`) on top of the
     * trait's `restrictedProperties` list, which cannot be redeclared here.
     */
    public function testInfrastructurePropertiesAreRestricted(): void
    {
        $document = new Document(['title' => 'test']);

        $ref = new ReflectionClass($document);
        $method = $ref->getMethod('getReflectionProperty');

        foreach (['embeddedParent', 'readOnly'] as $name) {
            $this->assertFalse($method->invoke(null, $name), "{$name} must not route to field storage");
        }

        // Dynamic fields have no declared property either.
        $this->assertFalse($method->invoke(null, 'title'));

        // A stored key with the same name stays ordinary data ...
        $document->set('readOnly', true);
        $this->assertTrue($document->get('readOnly'));
        // ... while the persistence flag is untouched.
        $this->assertFalse($document->isReadOnly());
        $document->markReadOnly();
        $this->assertTrue($document->isReadOnly());
        $this->assertTrue($document->get('readOnly'));

        $document->set('embeddedParent', ['parent' => null]);
        $this->assertNull($document->getEmbeddedParent());
        $this->assertSame(['parent' => null], $document->get('embeddedParent'));

        $document->unset('readOnly');
        $this->assertFalse($document->has('readOnly'));
        $this->assertTrue($document->isReadOnly());
    }

    /**
     * Tests that every `EntityTrait` storage property plus the Document
     * infrastructure properties stay blocked from field routing.
     *
     * Cake-side follow-up case (restricted list stays in sync with the
     * trait): here the invariant is behavioral, via `getReflectionProperty()`,
     * since the trait's `restrictedProperties` cannot be redeclared.
     */
    public function testRestrictedPropertiesStayInSync(): void
    {
        $traitProps = [];
        foreach ((new ReflectionClass(EntityTrait::class))->getProperties() as $property) {
            if ($property->isStatic()) {
                continue;
            }

            $traitProps[] = $property->getName();
        }

        $this->assertNotEmpty($traitProps);

        $ref = new ReflectionClass(Document::class);
        $method = $ref->getMethod('getReflectionProperty');

        foreach (array_merge($traitProps, ['embeddedParent', 'readOnly']) as $name) {
            $this->assertFalse($method->invoke(null, $name), "`{$name}` must stay restricted");
        }
    }

    /**
     * Tests getReflectionProperty returns a ReflectionProperty for concrete fields
     */
    public function testGetReflectionProperty(): void
    {
        $document = new class extends Document {
            protected int $id;

            protected string $title;
        };

        $ref = new ReflectionClass($document);
        $method = $ref->getMethod('getReflectionProperty');

        $this->assertInstanceOf(ReflectionProperty::class, $method->invoke(null, 'id'));
        $this->assertInstanceOf(ReflectionProperty::class, $method->invoke(null, 'title'));
        $this->assertFalse($method->invoke(null, 'nonexistent'));
        // Restricted properties should return false
        $this->assertFalse($method->invoke(null, 'dirty'));
        $this->assertFalse($method->invoke(null, 'reflectionCache'));
        // Document infrastructure properties should return false
        $this->assertFalse($method->invoke(null, 'embeddedParent'));
        $this->assertFalse($method->invoke(null, 'readOnly'));
    }

    /**
     * Tests setRawValue bypasses property hooks
     */
    public function testSetRawValueBypassesHooks(): void
    {
        $document = new class extends Document {
            protected string $title {
                set(string $value) {
                    $this->title = strtolower($value);
                }
            }
        };

        // Via set() (hooks fire)
        $document->set('title', 'HELLO');
        $this->assertSame('hello', $document->title);

        // Via raw value (hooks bypassed) - simulate hydration
        $ref = new ReflectionClass($document);
        $method = $ref->getMethod('setRawValue');
        $method->invoke($document, 'title', 'WORLD');
        $this->assertSame('WORLD', $document->title);
    }

    /**
     * Tests getRawValue bypasses property get hooks
     */
    public function testGetRawValueBypassesGetHooks(): void
    {
        $document = new class extends Document {
            protected string $title {
                get => strtoupper($this->title);
            }
        };

        // Set raw value first
        $ref = new ReflectionClass($document);
        $setMethod = $ref->getMethod('setRawValue');
        $setMethod->invoke($document, 'title', 'hello');

        // get() goes through hooks
        $this->assertSame('HELLO', $document->get('title'));

        // getRawValue() bypasses hooks
        $getMethod = $ref->getMethod('getRawValue');
        $this->assertSame('hello', $getMethod->invoke($document, 'title'));
    }

    /**
     * Tests that ODM-style hydration (useSetters=false) bypasses property hooks
     */
    public function testHydrationBypassesPropertyHooks(): void
    {
        $document = new class (['title' => 'HELLO'], [
            'useSetters' => false,
            'markClean' => true,
            'markNew' => false,
        ]) extends Document {
            protected string $title {
                set(string $value) {
                    $this->title = strtolower($value);
                }
            }
        };

        // Value should NOT have been lowercased during hydration
        $this->assertSame('HELLO', $document->title);
        $this->assertFalse($document->isDirty('title'));

        // Application writes should trigger hooks
        $document->title = 'WORLD';
        $this->assertSame('world', $document->title);
        $this->assertTrue($document->isDirty('title'));
    }

    /**
     * Tests that useSetters=true (default) fires property hooks
     */
    public function testConstructorWithSettersFiresHooks(): void
    {
        $document = new class (['title' => 'HELLO'], [
            'useSetters' => true,
        ]) extends Document {
            protected string $title {
                set(string $value) {
                    $this->title = strtolower($value);
                }
            }
        };

        // Hook should have fired
        $this->assertSame('hello', $document->title);
    }

    /**
     * Tests isModified with property hooks uses raw values
     */
    public function testIsModifiedUsesRawValues(): void
    {
        $document = new class extends Document {
            protected string $title {
                get => strtoupper($this->title);
            }
        };

        $document->set('title', 'hello', ['asOriginal' => true]);
        $document->clean();

        // Setting same raw value should not mark as dirty
        $document->set('title', 'hello');
        $this->assertFalse($document->isDirty('title'));

        // Setting different value should mark as dirty
        $document->set('title', 'world');
        $this->assertTrue($document->isDirty('title'));
    }

    /**
     * Tests combined get/set hooks work correctly
     */
    public function testCombinedHooks(): void
    {
        $document = new class extends Document {
            protected string $email {
                get => $this->email;
                set(string $value) {
                    $this->email = strtolower(trim($value));
                }
            }
        };

        $document->set('email', '  FOO@BAR.COM  ');
        $this->assertSame('foo@bar.com', $document->email);
        $this->assertSame('foo@bar.com', $document->get('email'));
    }

    /**
     * Tests virtual computed property via get hook
     */
    public function testVirtualPropertyGetHook(): void
    {
        $document = new class (['title' => 'Hello', 'author_name' => 'World'], [
            'useSetters' => false,
        ]) extends Document {
            protected string $title;

            protected string $author_name;

            protected string $full_title {
                get => $this->title . ' by ' . $this->author_name;
            }
        };

        $document->setVirtual(['full_title']);
        $this->assertSame('Hello by World', $document->get('full_title'));
    }

    /**
     * Tests clearReflectionCache works
     */
    public function testClearReflectionCache(): void
    {
        $document = new class extends Document {
            protected string $title;
        };

        // Access a property to populate cache
        $document->set('title', 'hello');

        // Clear should not cause errors
        $document::clearReflectionCache();

        // Should still work after clearing
        $document->set('title', 'world');
        $this->assertSame('world', $document->title);
    }

    /**
     * Tests dynamic fields work with getRawValue/setRawValue
     */
    public function testRawValueWithDynamicFields(): void
    {
        $document = new class extends Document {
            protected int $id;
        };

        $ref = new ReflectionClass($document);
        $setMethod = $ref->getMethod('setRawValue');
        $getMethod = $ref->getMethod('getRawValue');

        // Dynamic field (no property)
        $setMethod->invoke($document, 'dynamic_field', 'value');
        $this->assertSame('value', $getMethod->invoke($document, 'dynamic_field'));
    }

    /**
     * Tests getOriginalValues uses raw values (bypasses get hooks)
     */
    public function testGetOriginalValuesBypassesGetHooks(): void
    {
        $document = new class extends Document {
            protected string $title {
                get => strtoupper($this->title);
            }
        };

        $document->set('title', 'hello', ['asOriginal' => true]);
        $document->clean();

        $originals = $document->getOriginalValues();
        // Should return raw value, not hooked value
        $this->assertSame('hello', $originals['title']);
    }

    /**
     * Tests restricted properties includes reflectionCache
     */
    public function testReflectionCacheIsRestricted(): void
    {
        $ref = new ReflectionClass(Document::class);
        $method = $ref->getMethod('getReflectionProperty');

        $this->assertFalse($method->invoke(null, 'reflectionCache'));
    }

    /**
     * Tests that restricted properties cannot be get, set, checked, or unset
     * via document methods.
     */
    public function testRestrictedPropertiesCannotBeAccessedViaEntityMethods(): void
    {
        $document = new class (['id' => 1, 'title' => 'test']) extends Document {
            protected int $id;

            protected string $title;
        };

        foreach (['accessors', 'dirty'] as $name) {
            $this->assertNull($document->get($name), "get('{$name}') should return null");
            $this->assertFalse($document->has($name), "has('{$name}') should return false");
            $this->assertFalse($document->isDirty($name), "isDirty('{$name}') should return false");
            $this->assertNull($document->extract([$name])[$name], "extract(['{$name}']) should return null");
        }
    }

    /**
     * Tests that set() on restricted property names stores them as dynamic
     * fields and does not corrupt internal state.
     */
    public function testSetRestrictedPropertyNameDoesNotCorruptState(): void
    {
        $document = new class (['id' => 1, 'title' => 'test']) extends Document {
            protected int $id;

            protected string $title;
        };

        // Setting a field named 'dirty' should not overwrite the internal $dirty array
        $document->set('dirty', 'some value');
        $this->assertSame('some value', $document->get('dirty'));
        // Internal dirty tracking still works
        $this->assertTrue($document->isDirty('dirty'));
        $this->assertTrue($document->isDirty('id'));

        // Setting 'errors' should not overwrite internal $errors array
        $document->set('errors', 'some error data');
        $this->assertSame('some error data', $document->get('errors'));
        $this->assertSame([], $document->getErrors());

        // Setting 'new' should not change isNew()
        $document->set('new', false);
        $this->assertTrue($document->isNew());
        $this->assertFalse($document->get('new'));
    }

    /**
     * Tests that unset() on restricted property names does not corrupt internal state.
     */
    public function testUnsetRestrictedPropertyNameDoesNotCorruptState(): void
    {
        $document = new class (['id' => 1]) extends Document {
            protected int $id;
        };

        // Set then unset a field named after a restricted property
        $document->set('dirty', 'value');
        $this->assertTrue($document->has('dirty'));

        $document->unset('dirty');
        $this->assertFalse($document->has('dirty'));

        // Internal dirty tracking still works
        $this->assertTrue($document->isDirty('id'));

        // Unsetting 'errors' when it was never set as a field should be harmless
        $document->unset('errors');
        $this->assertSame([], $document->getErrors());
    }
}
