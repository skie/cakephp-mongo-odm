<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database;

use Cake\Core\Exception\CakeException;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Expression\IdentifierExpression;
use Crustum\Mongo\Database\Query\Query;
use Crustum\Mongo\Database\Query\QueryCompiler;
use Crustum\Mongo\Database\Query\SelectQuery;
use InvalidArgumentException;
use Traversable;
use function Crustum\Mongo\Database\Expression\outerRef;

/**
 * Tests the base Query class.
 *
 * Adapted from cake50/tests/TestCase/Database/QueryTest.php for the Mongo
 * query lifecycle (connection, collection, compile, sql, execute).
 *
 * @rewritten-from \Cake\Test\TestCase\Database\QueryTest
 */
class QueryTest extends TestCase
{
    use QueryAssertsTrait;

    /**
     * @var \Crustum\Mongo\Database\Connection
     */
    protected Connection $connection;

    /**
     * Set up before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = ConnectionManager::get('test_mongo');
    }

    /**
     * Test the constructor binds the connection and collection.
     *
     * @return void
     */
    public function testConstructor(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $this->assertSame($this->connection, $query->getConnection());
        $this->assertSame('articles', $query->getCollection());
    }

    /**
     * Test that a query with no connection has a null connection.
     *
     * @return void
     */
    public function testNoConnection(): void
    {
        $query = new SelectQuery();
        $this->assertNull($query->getConnection());
    }

    /**
     * Test setConnection returns $this and changes the connection.
     *
     * @return void
     */
    public function testSetConnection(): void
    {
        $query = new SelectQuery();
        $this->assertSame($query, $query->setConnection($this->connection));
        $this->assertSame($this->connection, $query->getConnection());
    }

    /**
     * Test from() sets the collection and returns $this.
     *
     * @return void
     */
    public function testFrom(): void
    {
        $query = new SelectQuery();
        $this->assertSame($query, $query->from('articles'));
        $this->assertSame('articles', $query->getCollection());
    }

    /**
     * Test the builder is exposed and shared.
     *
     * @return void
     */
    public function testGetBuilder(): void
    {
        $query = new SelectQuery();
        $this->assertInstanceOf(QueryCompiler::class, $query->getBuilder());
        $this->assertSame($query->getBuilder(), $query->getBuilder());
    }

    /**
     * Test compile() adds the collection to the compiled shape.
     *
     * @return void
     */
    public function testCompile(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $compiled = $query->compile();

        $this->assertQueryType(Query::TYPE_SELECT, $compiled);
        $this->assertSame('articles', $compiled['collection'] ?? null);
    }

    /**
     * Test compile() reflects the configured collection.
     *
     * @return void
     */
    public function testCompileCollectionChanges(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->from('posts');

        $this->assertSame('posts', $query->compile()['collection']);
    }

    /**
     * Test sql() returns a JSON string of the compiled query.
     *
     * @return void
     */
    public function testSql(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->where(['author_id' => 1]);

        $sql = $query->sql();
        $this->assertIsString($sql);
        $this->assertStringContainsString('articles', $sql);
        $this->assertStringContainsString('author_id', $sql);
        $this->assertJson($sql);
    }

    /**
     * Test execute() throws when no connection is set.
     *
     * @return void
     */
    public function testExecuteWithoutConnectionThrows(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('Query has no connection set.');

        $query = new SelectQuery();
        $query->execute();
    }

    /**
     * Test execute() on a select returns a Mongo cursor.
     *
     * @return void
     */
    public function testExecuteSelect(): void
    {
        $collection = $this->connection->getCollection('query_test');
        $collection->insertMany([
            ['title' => 'One'],
            ['title' => 'Two'],
        ]);

        $query = new SelectQuery($this->connection, 'query_test');
        $result = $query->execute();

        $this->assertInstanceOf(Traversable::class, $result);
        $this->assertCount(2, iterator_to_array($result, false));

        $collection->deleteMany([]);
    }

    /**
     * Test the clone operator produces an independent query.
     *
     * @return void
     */
    public function testClone(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->where(['author_id' => 1]);

        $clone = clone $query;

        $this->assertNotSame($query, $clone);
        $this->assertSame('articles', $clone->getCollection());
        $this->assertEquals($query->compile(), $clone->compile());
    }

    /**
     * Test the clone operator deep-clones the compiler.
     *
     * @return void
     */
    public function testCloneDeepClonesBuilder(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->where(['author_id' => 1]);

        $clone = clone $query;
        $clone->where(['published' => true]);

        // Mutating the clone must not affect the original.
        $this->assertFilter(['author_id' => 1], $query->compile());
        $this->assertFilter(['author_id' => 1, 'published' => true], $clone->compile());

        // The compilers themselves are distinct instances.
        $this->assertNotSame($query->getBuilder(), $clone->getBuilder());
    }

    /**
     * Test the clone operator deep-clones projection state.
     *
     * @return void
     */
    public function testCloneDeepClonesProjection(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->select(['title']);

        $clone = clone $query;
        $clone->select(['body']);

        $this->assertOptions(['projection' => ['title' => 1]], $query->compile());
        $this->assertOptions(['projection' => ['title' => 1, 'body' => 1]], $clone->compile());
    }

    /**
     * Test the clone operator deep-clones the expression builder.
     *
     * @return void
     */
    public function testCloneDeepClonesExpressionBuilder(): void
    {
        $query = new SelectQuery($this->connection, 'articles');

        $clone = clone $query;

        $this->assertNotSame($query->getBuilder()->expr(), $clone->getBuilder()->expr());
    }

    /**
     * Test empty where values do not set filter conditions.
     *
     * @return void
     */
    public function testWhereEmptyValues(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->where('');

        $this->assertFilter([], $query->compile());

        $query = new SelectQuery($this->connection, 'articles');
        $query->where([]);

        $this->assertFilter([], $query->compile());
    }

    /**
     * Test __debugInfo exposes the compiled sql.
     *
     * @return void
     */
    public function testDebugInfo(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $result = $query->__debugInfo();

        $this->assertIsString($result['sql']);
        $this->assertJson($result['sql']);
    }

    /**
     * Test the query stringifies to its sql representation.
     *
     * @return void
     */
    public function testToString(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $this->assertSame($query->sql(), (string)$query);
    }

    /**
     * Test the connection role accessors.
     *
     * @return void
     */
    public function testConnectionRole(): void
    {
        $query = new SelectQuery($this->connection, 'articles');

        $this->assertSame(Connection::ROLE_WRITE, $query->getConnectionRole());
        $this->assertSame($query, $query->setConnectionRole(Connection::ROLE_READ));
        $this->assertSame(Connection::ROLE_READ, $query->getConnectionRole());
        $this->assertSame($query, $query->useWriteRole());
        $this->assertSame(Connection::ROLE_WRITE, $query->getConnectionRole());
        $this->assertSame($query, $query->useReadRole());
        $this->assertSame(Connection::ROLE_READ, $query->getConnectionRole());
    }

    /**
     * Test from() with an alias pair exposes the alias.
     *
     * @return void
     */
    public function testFromAlias(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $this->assertSame($query, $query->from(['A' => 'articles']));

        $this->assertSame('articles', $query->getCollection());
        $this->assertSame('A', $query->getCollectionAlias());
    }

    /**
     * Test from() without the alias form has no alias.
     *
     * @return void
     */
    public function testFromWithoutAliasHasNoAlias(): void
    {
        $query = new SelectQuery($this->connection, 'articles');

        $this->assertNull($query->getCollectionAlias());
    }

    /**
     * Test from() chains a previously set field resolver.
     *
     * @return void
     */
    public function testFromAliasChainsPreviousResolver(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->setFieldResolver(static fn(string $field): string => 'x_' . $field);
        $query->from(['A' => 'articles']);

        $this->assertSame('articles', $query->getCollection());
        $this->assertSame('A', $query->getCollectionAlias());
    }

    /**
     * Test from() with an alias strips the alias from field references.
     *
     * @return void
     */
    public function testFromAliasStripsAliasFromFields(): void
    {
        $query = new SelectQuery($this->connection, 'x');
        $query->from(['A' => 'articles']);
        $query->where(['A.author_id' => 1]);

        $this->assertFilter(['author_id' => 1], $query->compile());
    }

    /**
     * Test from() rejects multiple pairs.
     *
     * @return void
     */
    public function testFromRejectsMultiplePairs(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SelectQuery())->from(['a' => 'x', 'b' => 'y']);
    }

    /**
     * Test from() rejects a non-string alias.
     *
     * @return void
     */
    public function testFromRejectsNonStringAlias(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SelectQuery())->from([0 => 'x']);
    }

    /**
     * Test from() rejects an empty alias.
     *
     * @return void
     */
    public function testFromRejectsEmptyAlias(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SelectQuery())->from(['' => 'x']);
    }

    /**
     * Test from() rejects a non-string collection.
     *
     * @return void
     */
    public function testFromRejectsNonStringCollection(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SelectQuery())->from(['a' => 123]);
    }

    /**
     * Test setFieldResolver returns $this.
     *
     * @return void
     */
    public function testSetFieldResolver(): void
    {
        $query = new SelectQuery($this->connection, 'articles');

        $this->assertSame($query, $query->setFieldResolver(null));
        $this->assertSame($query, $query->setFieldResolver(static fn(string $field): string => $field));
    }

    /**
     * Test join() requires a connection.
     *
     * @return void
     */
    public function testJoinRequiresConnection(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('Join requires a connection.');

        (new SelectQuery())->join('profiles', static fn(SelectQuery $q): SelectQuery => $q);
    }

    /**
     * Test join() with a plain collection name.
     *
     * @return void
     */
    public function testJoinStringForm(): void
    {
        $query = new SelectQuery($this->connection, 'authors');
        $this->assertSame($query, $query->join('profiles', static function (SelectQuery $q): SelectQuery {
            return $q->where(['status' => 'active']);
        }));

        $this->assertSame(['profiles' => 'profiles'], $query->getJoinAliases());

        $pipeline = $query->compile()['pipeline'];
        $lookup = $pipeline[0]['$lookup'];
        $this->assertSame('profiles', $lookup['from']);
        $this->assertSame('profiles', $lookup['as']);
        $this->assertSame([['$match' => ['status' => 'active']]], $lookup['pipeline']);
    }

    /**
     * Test leftJoin() with asArray keeps the nested array.
     *
     * @return void
     */
    public function testLeftJoinAsArray(): void
    {
        $query = new SelectQuery($this->connection, 'authors');
        $query->leftJoin(
            ['p' => 'profiles'],
            static function (SelectQuery $q): SelectQuery {
                return $q->where(['status' => 'active']);
            },
            ['asArray' => true],
        );

        $this->assertSame(['p' => 'profiles'], $query->getJoinAliases());

        $pipeline = $query->compile()['pipeline'];
        $this->assertCount(1, $pipeline);
        $this->assertSame('profiles', $pipeline[0]['$lookup']['from']);
        $this->assertSame('p', $pipeline[0]['$lookup']['as']);
    }

    /**
     * Test join() rewrites target-prefixed and source fields.
     *
     * @return void
     */
    public function testJoinRewritesTargetAndSourceFields(): void
    {
        $query = new SelectQuery($this->connection, 'authors');
        $query->join(
            ['jt' => 'tags'],
            static function (SelectQuery $q): SelectQuery {
                return $q->where(['jt.status' => 'active', 'authors.name' => 'x']);
            },
        );

        $lookup = $query->compile()['pipeline'][0]['$lookup'];
        $this->assertSame(['name' => '$authors.name'], $lookup['let']);
        $this->assertSame(
            [['$match' => ['status' => 'active', 'name' => 'x']]],
            $lookup['pipeline'],
        );
    }

    /**
     * Test join() extracts source field references from $expr.
     *
     * @return void
     */
    public function testJoinRewritesExprSourceRef(): void
    {
        $query = new SelectQuery($this->connection, 'authors');
        $query->join(
            ['jt' => 'authors_tags'],
            static fn(SelectQuery $q): SelectQuery => $q->where(
                static fn($exp) => $exp->equalFields('authors._id', 'jt.tag_id'),
            ),
        );

        $lookup = $query->compile()['pipeline'][0]['$lookup'];
        $this->assertSame(['source__id' => '$_id'], $lookup['let']);
        $this->assertSame(
            [['$match' => ['$expr' => ['$eq' => ['$$source__id', '$tag_id']]]]],
            $lookup['pipeline'],
        );
    }

    /**
     * Test join() tolerates a raw $expr filter value.
     *
     * @return void
     */
    public function testJoinWithRawExprValue(): void
    {
        $query = new SelectQuery($this->connection, 'authors');
        $query->join(
            ['jt' => 'tags'],
            static fn(SelectQuery $q): SelectQuery => $q->where(['$expr' => 'raw']),
        );

        $lookup = $query->compile()['pipeline'][0]['$lookup'];
        $this->assertSame(['$match' => ['$expr' => 'raw']], $lookup['pipeline'][0]);
    }

    /**
     * Test whereNotInList() with allowEmpty matches nothing on empty input.
     *
     * @return void
     */
    public function testWhereNotInListAllowEmpty(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->whereNotInList('status', [], ['allowEmpty' => true]);

        $this->assertArrayHasKey('$expr', $query->compile()['filter']);
    }

    /**
     * Test whereNotInListOrNull() with allowEmpty matches everything on empty input.
     *
     * @return void
     */
    public function testWhereNotInListOrNullAllowEmpty(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->whereNotInListOrNull('status', [], ['allowEmpty' => true]);

        $this->assertArrayHasKey('$expr', $query->compile()['filter']);
    }

    /**
     * Test orderByAsc() variants.
     *
     * @return void
     */
    public function testOrderByAsc(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->orderByAsc('title');
        $this->assertOptions(['sort' => ['title' => 1]], $query->compile());

        $query = new SelectQuery($this->connection, 'articles');
        $query->orderByAsc(static fn($exp, $q): string => 'title');
        $this->assertOptions(['sort' => ['title' => 1]], $query->compile());
    }

    /**
     * Test orderByAsc() accepts an expression.
     *
     * @return void
     */
    public function testOrderByAscExpression(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->orderByAsc($query->identifier('title'));

        $sort = $query->compile()['options']['sort'];
        $this->assertCount(1, $sort);
        $this->assertSame(1, array_values($sort)[0]);
    }

    /**
     * Test orderByDesc() variants.
     *
     * @return void
     */
    public function testOrderByDesc(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->orderByDesc('title');
        $this->assertOptions(['sort' => ['title' => -1]], $query->compile());

        $query = new SelectQuery($this->connection, 'articles');
        $query->orderByDesc($query->identifier('title'), true);

        $sort = $query->compile()['options']['sort'];
        $this->assertCount(1, $sort);
        $this->assertSame(-1, array_values($sort)[0]);
    }

    /**
     * Test orderByDesc() accepts a closure.
     *
     * @return void
     */
    public function testOrderByDescClosure(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->orderByDesc(static fn($exp, $q): string => 'title');

        $this->assertOptions(['sort' => ['title' => -1]], $query->compile());
    }

    /**
     * Test orderByAsc() overwrite replaces the sort.
     *
     * @return void
     */
    public function testOrderByAscOverwrite(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->orderByAsc('a')->orderByAsc('b', true);

        $this->assertOptions(['sort' => ['b' => 1]], $query->compile());
    }

    /**
     * Test clause() exposes each named clause.
     *
     * @return void
     */
    public function testClause(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->where(['author_id' => 1]);
        $query->select(['title']);
        $query->orderBy(['title' => -1]);
        $query->groupBy('status');
        $query->having(['total' => ['$gt' => 1]]);
        $query->limit(5);
        $query->skip(2);
        $query->pipeline([['$limit' => 3]]);
        $query->options(['comment' => 'hi']);

        $this->assertFilter(['author_id' => 1], ['filter' => $query->clause('where')]);
        $this->assertSame(['title' => 1], $query->clause('select'));
        $this->assertSame(['title' => -1], $query->clause('order'));
        $this->assertSame(['status'], $query->clause('group'));
        $this->assertSame(5, $query->clause('limit'));
        $this->assertSame(2, $query->clause('skip'));
        $this->assertSame(2, $query->clause('offset'));
        $this->assertNotEmpty($query->clause('pipeline'));
        $this->assertArrayHasKey('comment', $query->clause('options'));
    }

    /**
     * Test clause() exposes the having conditions.
     *
     * @return void
     */
    public function testClauseHaving(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->having(['total' => ['$gt' => 1]]);

        $this->assertNotEmpty($query->clause('having'));
    }

    /**
     * Test clause() rejects unknown names.
     *
     * @return void
     */
    public function testClauseRejectsUnknown(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SelectQuery())->clause('nope');
    }

    /**
     * Test identifier() wraps a field name.
     *
     * @return void
     */
    public function testIdentifier(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $identifier = $query->identifier('title');

        $this->assertInstanceOf(IdentifierExpression::class, $identifier);
        $this->assertSame('title', $identifier->getIdentifier());
    }

    /**
     * Test __debugInfo() degrades when the query cannot compile.
     *
     * @return void
     */
    public function testDebugInfoIncompleteQuery(): void
    {
        $query = new SelectQuery($this->connection, 'authors');
        $query->where(['author_id' => outerRef('_id')]);
        $info = $query->__debugInfo();

        $this->assertSame('SQL could not be generated for this query as it is incomplete.', $info['sql']);
    }
}
