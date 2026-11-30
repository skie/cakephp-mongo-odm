<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Exception;

use Cake\ORM\Entity;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\ODM\Exception\PersistenceFailedException;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

/**
 * Tests the PersistenceFailedException class.
 */
#[CoversClass(PersistenceFailedException::class)]
class PersistenceFailedExceptionTest extends TestCase
{
    /**
     * Test a string message renders the failure template.
     *
     * @return void
     */
    public function testStringMessage(): void
    {
        $document = new Entity(['title' => 'Hello']);
        $exception = new PersistenceFailedException($document, 'save');

        $this->assertSame('save', $exception->getMessage());
        $this->assertSame($document, $exception->getDocument());
    }

    /**
     * Test an array message appends flattened entity errors.
     *
     * @return void
     */
    public function testArrayMessageWithErrors(): void
    {
        $document = new Entity(['title' => '']);
        $document->setError('title', 'Required');

        $exception = new PersistenceFailedException($document, ['save']);

        $this->assertStringContainsString('Document save failure.', $exception->getMessage());
        $this->assertStringContainsString('title.0: "Required"', $exception->getMessage());
        $this->assertSame($document, $exception->getDocument());
    }

    /**
     * Test an array message without errors keeps the default template.
     *
     * @return void
     */
    public function testArrayMessageWithoutErrors(): void
    {
        $document = new Entity(['title' => 'Hello']);
        $exception = new PersistenceFailedException($document, ['save']);

        $this->assertSame('Document save failure.', $exception->getMessage());
    }

    /**
     * Test code and previous exceptions pass through.
     *
     * @return void
     */
    public function testCodeAndPrevious(): void
    {
        $document = new Entity(['title' => 'Hello']);
        $previous = new RuntimeException('root cause');
        $exception = new PersistenceFailedException($document, 'save', 42, $previous);

        $this->assertSame(42, $exception->getCode());
        $this->assertSame($previous, $exception->getPrevious());
    }
}
