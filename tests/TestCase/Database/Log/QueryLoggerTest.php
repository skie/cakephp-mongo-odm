<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Log;

use Cake\Database\Log\LoggedQuery;
use Cake\Log\Log;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Log\QueryLogger;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for the QueryLogger Cake Log bridge.
 */
#[CoversClass(QueryLogger::class)]
class QueryLoggerTest extends TestCase
{
    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        Log::drop('query_logger_test');
        parent::tearDown();
    }

    /**
     * Test the constructor applies the default scopes and connection.
     *
     * @return void
     */
    public function testConstructorDefaults(): void
    {
        $logger = new QueryLogger();

        $this->assertSame(QueryLogger::SCOPES, $logger->getConfig('scopes'));
        $this->assertSame('', $logger->getConfig('connection'));
    }

    /**
     * Test plain messages are forwarded with scope and connection context.
     *
     * @return void
     */
    public function testLogPlainMessage(): void
    {
        Log::setConfig('query_logger_test', [
            'className' => 'Array',
            'scopes' => QueryLogger::SCOPES,
        ]);
        $logger = new QueryLogger();

        $logger->log('debug', 'hello');

        $messages = Log::engine('query_logger_test')->read();
        $this->assertNotEmpty($messages);
        $this->assertStringContainsString('hello', (string)array_pop($messages));
    }

    /**
     * Test LoggedQuery context falls back to the configured connection.
     *
     * @return void
     */
    public function testLogLoggedQuery(): void
    {
        Log::setConfig('query_logger_test', [
            'className' => 'Array',
            'scopes' => QueryLogger::SCOPES,
        ]);
        $logger = new QueryLogger(['connection' => 'test']);
        $query = new LoggedQuery();
        $query->setContext([
            'query' => '{"find": "articles"}',
            'took' => 12,
            'numRows' => 3,
        ]);

        $logger->log('debug', '{"find": "articles"}', ['query' => $query]);

        $messages = Log::engine('query_logger_test')->read();
        $this->assertNotEmpty($messages);
        $message = (string)array_pop($messages);
        $this->assertStringContainsString('connection=test', $message);
        $this->assertStringContainsString('role=mongo', $message);
        $this->assertStringContainsString('duration=12', $message);
        $this->assertStringContainsString('rows=3', $message);
    }

    /**
     * Test an empty connection in context falls back to the configured one.
     *
     * @return void
     */
    public function testLogLoggedQueryEmptyConnectionFallback(): void
    {
        Log::setConfig('query_logger_test', [
            'className' => 'Array',
            'scopes' => QueryLogger::SCOPES,
        ]);
        $logger = new QueryLogger(['connection' => 'fallback']);
        $query = new LoggedQuery();
        $query->setContext([
            'query' => '{"find": "articles"}',
            'took' => 1,
            'numRows' => 0,
        ]);

        $logger->log('debug', '{"find": "articles"}', ['query' => $query, 'connection' => '']);

        $messages = Log::engine('query_logger_test')->read();
        $this->assertNotEmpty($messages);
        $this->assertStringContainsString('connection=fallback', (string)array_pop($messages));
    }
}
