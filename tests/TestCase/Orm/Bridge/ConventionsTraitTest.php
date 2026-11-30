<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Orm\Bridge;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Entity;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Orm\Bridge\ConventionsTrait;

/**
 * Tests the ConventionsTrait field helpers.
 *
 * No `CoversClass` attribute on purpose: trait targets resolve to an empty
 * coverage filter (see `docs/working-memory/coverage-w1-status.md` F2).
 */
class ConventionsTraitTest extends TestCase
{
    /**
     * @var object
     */
    protected object $host;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->host = new class {
            use ConventionsTrait;

            /**
             * @var string
             */
            public string $name = 'FileRows';

            /**
             * @var string
             */
            public string $propertyName = 'fileRows';

            /**
             * @param \Cake\Datasource\EntityInterface|array<string, mixed> $row Row.
             * @param string $field Field name.
             * @return mixed
             */
            public function extract(EntityInterface|array $row, string $field): mixed
            {
                return $this->extractField($row, $field);
            }

            /**
             * @param \Cake\Datasource\EntityInterface|array<string, mixed> $row Row.
             * @param mixed $value Value.
             * @param string|null $nestKey Override.
             * @return void
             */
            public function attach(EntityInterface|array &$row, mixed $value, ?string $nestKey = null): void
            {
                $this->attachToRow($row, $value, $nestKey);
            }

            /**
             * @return string
             */
            public function defaultProp(): string
            {
                return $this->defaultProperty();
            }

            /**
             * @param string $name Name.
             * @return string
             */
            public function modelKeyFor(string $name): string
            {
                return $this->modelKey($name);
            }
        };
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        unset($this->host);

        parent::tearDown();
    }

    /**
     * Test field extraction from entities and arrays.
     *
     * @return void
     */
    public function testExtractField(): void
    {
        $this->assertSame('x', $this->host->extract(new Entity(['title' => 'x']), 'title'));
        $this->assertSame('x', $this->host->extract(['title' => 'x'], 'title'));
        $this->assertNull($this->host->extract(['other' => 1], 'title'));
    }

    /**
     * Test attaching values to entities and arrays.
     *
     * @return void
     */
    public function testAttachToRow(): void
    {
        $entity = new Entity(['title' => 'x']);
        $this->host->attach($entity, 'v');
        $this->assertSame('v', $entity->get('fileRows'));

        $this->host->attach($entity, 'w', 'custom');
        $this->assertSame('w', $entity->get('custom'));

        $row = ['title' => 'x'];
        $this->host->attach($row, 'v');
        $this->assertSame('v', $row['fileRows']);
    }

    /**
     * Test naming conventions.
     *
     * @return void
     */
    public function testConventions(): void
    {
        $this->assertSame('file_rows', $this->host->defaultProp());
        $this->assertSame('file_id', $this->host->modelKeyFor('Files'));
        $this->assertSame('file_id', $this->host->modelKeyFor('TestApp.Files'));
    }
}
