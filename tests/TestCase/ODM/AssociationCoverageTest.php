<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM;

use Cake\Core\Configure;
use Cake\Database\Exception\DatabaseException;
use Closure;
use Crustum\Mongo\Database\Expression\ComparisonExpression;
use Crustum\Mongo\Database\Expression\IdentifierExpression;
use Crustum\Mongo\Database\Expression\QueryExpression as DbQueryExpression;
use Crustum\Mongo\Database\Query\SelectQuery as DbSelectQuery;
use Crustum\Mongo\ODM\Association;
use Crustum\Mongo\ODM\Association\HasOne;
use Crustum\Mongo\ODM\Query\SelectQuery;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use TestApp\Model\Collection\ArticlesCollection;
use TestPlugin\Model\Collection\CommentsCollection as PluginCommentsCollection;

/**
 * Covers per-document subquery substitution and pipeline option flows in Association.
 *
 * All entry points are public API: `conditionsForDocument()`, `attachTo()`,
 * `buildPipeline()`, `defaultRowValue()`, `formatAssociationResults()`,
 * `getTarget()` and the public association constructor. Live Mongo is used
 * for subquery evaluation through the ODM TestCase harness.
 */
#[CoversClass(Association::class)]
class AssociationCoverageTest extends TestCase
{
    /**
     * Fixtures.
     *
     * @var string[]
     */
    protected array $fixtures = [
        'plugin.Crustum/Mongo.Articles',
        'plugin.Crustum/Mongo.Comments',
    ];

    /**
     * Setup.
     */
    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('App.namespace', 'TestApp');
    }

    /**
     * Tear down.
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        $this->getCollectionLocator()->clear();
    }

    /**
     * Builds a has-one Comments association with a disabled foreign key.
     *
     * @param array<string, mixed> $options Association options.
     * @return \Crustum\Mongo\ODM\Association\HasOne
     */
    private function commentsAssoc(array $options = []): HasOne
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasOne('Comments', ['foreignKey' => false] + $options);

        return $articles->getAssociation('Comments');
    }

    /**
     * Builds a database-layer subquery over the comments collection.
     *
     * @param array<int|string, mixed> $select Projection.
     * @param array<string, mixed>|\Closure $filter Filter conditions.
     * @return \Crustum\Mongo\Database\Query\SelectQuery
     */
    private function commentSubquery(array $select, array|Closure $filter): DbSelectQuery
    {
        return $this->getMongoConnection()
            ->selectQuery($select)
            ->from(['RecentComments' => 'comments'])
            ->where($filter);
    }

    /**
     * A comparison subquery that resolves to a scalar substitutes the value.
     */
    public function testConditionsForDocumentComparisonEvaluatedScalar(): void
    {
        $assoc = $this->commentsAssoc();
        $sub = $this->commentSubquery(
            ['RecentComments._id'],
            ['RecentComments._id' => '000000000000000000000001'],
        );
        $assoc->setConditions(
            fn(DbQueryExpression $exp, SelectQuery $query): DbQueryExpression => $exp->equals('Comments._id', $sub),
        );

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertNotNull($bound);
        $this->assertSame('000000000000000000000001', (string)$bound['Comments._id']);
    }

    /**
     * An empty comparison subquery on a string field matches nothing via `$in`.
     */
    public function testConditionsForDocumentComparisonNullStringField(): void
    {
        $assoc = $this->commentsAssoc();
        $sub = $this->commentSubquery(
            ['RecentComments._id'],
            ['RecentComments._id' => '000000000000000000000099'],
        );
        $assoc->setConditions(
            fn(DbQueryExpression $exp, SelectQuery $query): DbQueryExpression => $exp->equals('Comments._id', $sub),
        );

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertNotNull($bound);
        $this->assertSame(['$in' => []], $bound['Comments._id']);
    }

    /**
     * An empty comparison subquery on an identifier field matches nothing via `$in`.
     */
    public function testConditionsForDocumentComparisonNullIdentifierField(): void
    {
        $assoc = $this->commentsAssoc();
        $sub = $this->commentSubquery(
            ['RecentComments._id'],
            ['RecentComments._id' => '000000000000000000000099'],
        );
        $assoc->setConditions(
            fn(DbQueryExpression $exp, SelectQuery $query): DbQueryExpression => $exp->equals(
                new IdentifierExpression('Comments._id'),
                $sub,
            ),
        );

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertNotNull($bound);
        $this->assertSame(['$in' => []], $bound['Comments._id']);
    }

    /**
     * An empty comparison subquery on a non-string field matches nothing via `$expr`.
     */
    public function testConditionsForDocumentComparisonNullOtherField(): void
    {
        $assoc = $this->commentsAssoc();
        $sub = $this->commentSubquery(
            ['RecentComments._id'],
            ['RecentComments._id' => '000000000000000000000099'],
        );
        $comparison = new ComparisonExpression(new DbQueryExpression(['a' => 1]), $sub, '$eq');
        $assoc->setConditions(
            fn(DbQueryExpression $exp, SelectQuery $query): DbQueryExpression => $exp->add($comparison),
        );

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertSame(['$expr' => ['$eq' => [1, 0]]], $bound);
    }

    /**
     * An array condition subquery that resolves to a scalar substitutes the value.
     */
    public function testConditionsForDocumentArrayEvaluatedScalar(): void
    {
        $assoc = $this->commentsAssoc();
        $assoc->setConditions([
            'Comments._id' => $this->commentSubquery(
                ['RecentComments._id'],
                ['RecentComments._id' => '000000000000000000000001'],
            ),
        ]);

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertNotNull($bound);
        $this->assertSame('000000000000000000000001', (string)$bound['Comments._id']);
    }

    /**
     * An empty array subquery on an operator-suffixed string key matches nothing via `$in`.
     */
    public function testConditionsForDocumentArrayNullStringKeyWithOperator(): void
    {
        $assoc = $this->commentsAssoc();
        $assoc->setConditions([
            'Comments._id !=' => $this->commentSubquery(
                ['RecentComments._id'],
                ['RecentComments._id' => '000000000000000000000099'],
            ),
        ]);

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertNotNull($bound);
        $this->assertSame(['$in' => []], $bound['Comments._id']);
    }

    /**
     * An empty array subquery on an integer key matches nothing via `$expr`.
     */
    public function testConditionsForDocumentArrayNullIntKey(): void
    {
        $assoc = $this->commentsAssoc();
        $assoc->setConditions([
            '$or' => [
                $this->commentSubquery(
                    ['RecentComments._id'],
                    ['RecentComments._id' => '000000000000000000000099'],
                ),
            ],
        ]);

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertNotNull($bound);
        $this->assertSame(['$expr' => ['$eq' => [1, 0]]], $bound['$or'][0]);
    }

    /**
     * An array subquery on an integer key that resolves substitutes the scalar.
     */
    public function testConditionsForDocumentArrayEvaluatedIntKey(): void
    {
        $assoc = $this->commentsAssoc();
        $assoc->setConditions([
            '$or' => [
                $this->commentSubquery(
                    ['RecentComments._id'],
                    ['RecentComments._id' => '000000000000000000000001'],
                ),
            ],
        ]);

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertNotNull($bound);
        $this->assertSame('000000000000000000000001', (string)$bound['$or'][0]);
    }

    /**
     * A nested expression holding a subquery substitutes the scalar.
     */
    public function testConditionsForDocumentNestedQueryExpression(): void
    {
        $assoc = $this->commentsAssoc();
        $sub = $this->commentSubquery(
            ['RecentComments._id'],
            ['RecentComments._id' => '000000000000000000000001'],
        );
        $assoc->setConditions(
            function (DbQueryExpression $exp, SelectQuery $query) use ($sub): DbQueryExpression {
                $inner = new DbQueryExpression();
                $inner->equals('Comments._id', $sub);

                return $exp->add($inner);
            },
        );

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertNotNull($bound);
        $this->assertSame('000000000000000000000001', (string)$bound['Comments._id']);
    }

    /**
     * A doubly nested array holding a subquery substitutes the scalar.
     */
    public function testConditionsForDocumentNestedArrayRecursion(): void
    {
        $assoc = $this->commentsAssoc();
        $assoc->setConditions([
            '$or' => [
                [
                    'Comments._id' => $this->commentSubquery(
                        ['RecentComments._id'],
                        ['RecentComments._id' => '000000000000000000000001'],
                    ),
                ],
            ],
        ]);

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertNotNull($bound);
        $this->assertSame('000000000000000000000001', (string)$bound['$or'][0]['Comments._id']);
    }

    /**
     * An expression nested inside a plain conditions array substitutes the scalar.
     */
    public function testConditionsForDocumentQueryExpressionInsideArray(): void
    {
        $assoc = $this->commentsAssoc();
        $inner = new DbQueryExpression();
        $inner->equals(
            'Comments._id',
            $this->commentSubquery(
                ['RecentComments._id'],
                ['RecentComments._id' => '000000000000000000000001'],
            ),
        );
        $assoc->setConditions(['key' => $inner]);

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertNotNull($bound);
        $this->assertSame(
            '000000000000000000000001',
            (string)$bound['key']->getConditions()['Comments._id'],
        );
    }

    /**
     * Parent-column references bind to document values for the subquery.
     */
    public function testConditionsForDocumentParentColumnBinding(): void
    {
        $assoc = $this->commentsAssoc();
        $assoc->setConditions(
            function (DbQueryExpression $exp, SelectQuery $query): DbQueryExpression {
                $sub = $query->getConnection()
                    ->selectQuery(['RecentComments._id'])
                    ->from(['RecentComments' => 'comments'])
                    ->where(
                        fn(DbQueryExpression $e): DbQueryExpression => $e->equals(
                            new IdentifierExpression('Articles._id'),
                            new IdentifierExpression('RecentComments.article_id'),
                        ),
                    )
                    ->orderBy(['RecentComments.created' => 'DESC'])
                    ->limit(1);

                return $exp->equals('Comments._id', $sub);
            },
        );

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertNotNull($bound);
        $this->assertSame('000000000000000000000004', (string)$bound['Comments._id']);
    }

    /**
     * A parent-column reference missing on the document binds null and matches nothing.
     */
    public function testConditionsForDocumentParentColumnMissingBindsNull(): void
    {
        $assoc = $this->commentsAssoc();
        $assoc->setConditions(
            function (DbQueryExpression $exp, SelectQuery $query): DbQueryExpression {
                $sub = $query->getConnection()
                    ->selectQuery(['RecentComments._id'])
                    ->from(['RecentComments' => 'comments'])
                    ->where(
                        fn(DbQueryExpression $e): DbQueryExpression => $e->equals(
                            new IdentifierExpression('Articles.nonexistent'),
                            new IdentifierExpression('RecentComments.article_id'),
                        ),
                    )
                    ->limit(1);

                return $exp->equals('Comments._id', $sub);
            },
        );

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertNotNull($bound);
        $this->assertSame(['$in' => []], $bound['Comments._id']);
    }

    /**
     * The first projection column present in the row wins over later columns.
     */
    public function testConditionsForDocumentFirstProjectionColumnWins(): void
    {
        $assoc = $this->commentsAssoc();
        $assoc->setConditions([
            'Comments._id' => $this->commentSubquery(
                ['RecentComments.missing', 'RecentComments._id'],
                ['RecentComments._id' => '000000000000000000000001'],
            ),
        ]);

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertNotNull($bound);
        $this->assertSame('000000000000000000000001', (string)$bound['Comments._id']);
    }

    /**
     * A matching row without a projected column resolves to null and matches nothing.
     */
    public function testConditionsForDocumentProjectionMissMatchesNothing(): void
    {
        $assoc = $this->commentsAssoc();
        $assoc->setConditions([
            'Comments._id' => $this->commentSubquery(
                ['RecentComments.missing'],
                ['RecentComments._id' => '000000000000000000000001'],
            ),
        ]);

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');
        $bound = $assoc->conditionsForDocument($document);

        $this->assertNotNull($bound);
        $this->assertSame(['$in' => []], $bound['Comments._id']);
    }

    /**
     * Array conditions without a subquery return null.
     */
    public function testConditionsForDocumentWithoutSubqueryReturnsNull(): void
    {
        $assoc = $this->commentsAssoc();
        $assoc->setConditions(['Comments.published' => 'Y']);

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');

        $this->assertNull($assoc->conditionsForDocument($document));
    }

    /**
     * A closure returning an array without a subquery returns null.
     */
    public function testConditionsForDocumentClosureArrayWithoutSubqueryReturnsNull(): void
    {
        $assoc = $this->commentsAssoc();
        $assoc->setConditions(
            fn(DbQueryExpression $exp, SelectQuery $query): array => ['Comments.published' => 'Y'],
        );

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');

        $this->assertNull($assoc->conditionsForDocument($document));
    }

    /**
     * A closure returning a non-expression value returns null.
     */
    public function testConditionsForDocumentClosureNonExpressionReturnsNull(): void
    {
        $assoc = $this->commentsAssoc();
        $assoc->setConditions(
            fn(DbQueryExpression $exp, SelectQuery $query): string => 'not-an-expression',
        );

        $document = $this->getCollectionLocator()->get('Articles')->get('000000000000000000000001');

        $this->assertNull($assoc->conditionsForDocument($document));
    }

    /**
     * An association without conditions returns null.
     */
    public function testConditionsForDocumentWithoutConditionsReturnsNull(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasOne('Comments');

        $assoc = $articles->getAssociation('Comments');

        $document = $articles->get('000000000000000000000001');

        $this->assertNull($assoc->conditionsForDocument($document));
    }

    /**
     * Mismatched join key counts raise through attachTo.
     */
    public function testAttachToMismatchedJoinKeyCounts(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $assoc = $articles->getAssociation('Comments');

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('Cannot match provided foreignKey for `Comments`');
        $assoc->attachTo($articles->find(), ['foreignKey' => ['article_id', 'user_id']]);
    }

    /**
     * An empty binding key raises through attachTo.
     */
    public function testAttachToEmptyBindingKey(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $assoc = $articles->getAssociation('Comments');
        $assoc->setBindingKey([]);

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('does not define a primary key');
        $assoc->attachTo($articles->find(), ['foreignKey' => 'article_id']);
    }

    /**
     * A belongsTo with a null foreign key builds a pipeline without join keys.
     */
    public function testBuildPipelineNullForeignKeySkipsJoinKeys(): void
    {
        $comments = $this->getCollectionLocator()->get('Comments');
        $comments->belongsTo('Articles');

        $assoc = $comments->getAssociation('Articles');
        $assoc->setForeignKey(null);

        $pipeline = $assoc->buildPipeline([]);

        $this->assertNotEmpty($pipeline);
    }

    /**
     * A false foreign key skips join key resolution in the pipeline.
     */
    public function testBuildPipelineFalseForeignKey(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $assoc = $articles->getAssociation('Comments');

        $pipeline = $assoc->buildPipeline(['foreignKey' => false]);

        $this->assertIsArray($pipeline);
    }

    /**
     * An empty-string foreign key resolves to no pipeline fields.
     */
    public function testBuildPipelineEmptyStringForeignKey(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $assoc = $articles->getAssociation('Comments');

        $pipeline = $assoc->buildPipeline(['foreignKey' => '']);

        $this->assertIsArray($pipeline);
    }

    /**
     * Matching with a field list projects the loaded association documents.
     */
    public function testBuildPipelineMatchingFieldList(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $assoc = $articles->getAssociation('Comments');

        $pipeline = $assoc->buildPipeline([
            'matching' => true,
            'conditions' => ['published' => 'Y'],
            'fields' => ['comment', 'published'],
        ]);

        $this->assertNotEmpty($pipeline);
        $found = false;
        foreach ($pipeline as $stage) {
            if (isset($stage['$match']['comments.published'])) {
                $found = true;
            }
        }
        $this->assertTrue($found, 'Expected a prefixed match on comments.published');
    }

    /**
     * Matching with aliased, custom and empty field specs normalizes the projection.
     */
    public function testBuildPipelineMatchingAssocFields(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $assoc = $articles->getAssociation('Comments');

        $pipeline = $assoc->buildPipeline([
            'matching' => true,
            'conditions' => ['published' => 'Y'],
            'fields' => ['Comments.title' => 'upper', 'Comments.' => 1, 'comment' => 1],
        ]);

        $this->assertNotEmpty($pipeline);
    }

    /**
     * Matching with only empty field specs keeps the pipeline without a projection.
     */
    public function testBuildPipelineMatchingEmptyFieldSpec(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $assoc = $articles->getAssociation('Comments');

        $pipeline = $assoc->buildPipeline([
            'matching' => true,
            'conditions' => ['published' => 'Y'],
            'fields' => ['Comments.' => 1],
        ]);

        $this->assertNotEmpty($pipeline);
    }

    /**
     * Matching with expression and group conditions rewrites post-unwind paths.
     */
    public function testBuildPipelineMatchingExpressionAndGroupConditions(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasOne('Comments');

        $assoc = $articles->getAssociation('Comments');

        $pipeline = $assoc->buildPipeline([
            'matching' => true,
            'conditions' => [
                '$expr' => [
                    '$and' => [
                        ['$eq' => ['$Articles._id', '$Comments.article_id']],
                        ['$eq' => ['$comment', '$published']],
                        ['$eq' => ['$a.b', '$c']],
                    ],
                ],
                'OR' => [
                    ['published' => 'Y'],
                    ['title' => 'x'],
                ],
            ],
            'sort' => ['created' => 'DESC'],
            'skip' => 1,
            'limit' => 1,
        ]);

        $this->assertNotEmpty($pipeline);
    }

    /**
     * A narrowed field list excludes the identifier in the lookup sub-pipeline.
     */
    public function testBuildPipelineLookupSubPipelineExcludesId(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $assoc = $articles->getAssociation('Comments');

        $pipeline = $assoc->buildPipeline(['fields' => ['comment' => 1]]);

        $project = null;
        foreach ($pipeline as $stage) {
            foreach ($stage as $operator => $value) {
                if ($operator !== '$lookup' || !is_array($value)) {
                    continue;
                }
                foreach ($value['pipeline'] ?? [] as $subStage) {
                    if (isset($subStage['$project'])) {
                        $project = $subStage['$project'];
                    }
                }
            }
        }

        $this->assertNotNull($project);
        $this->assertSame(0, $project['_id']);
        $this->assertSame(1, $project['comment']);
    }

    /**
     * Has-one lookup options flow into the sub-pipeline with auto fields.
     */
    public function testBuildPipelineLookupSubPipelineFullOptions(): void
    {
        $assoc = $this->commentsAssoc();

        $pipeline = $assoc->buildPipeline([
            'fields' => ['comment' => 1],
            'autoFields' => true,
            'conditions' => ['published' => 'Y'],
            'sort' => ['created' => 'DESC'],
            'skip' => 1,
            'limit' => 1,
        ]);

        $project = null;
        foreach ($pipeline as $stage) {
            foreach ($stage as $operator => $value) {
                if ($operator !== '$lookup' || !is_array($value)) {
                    continue;
                }
                foreach ($value['pipeline'] ?? [] as $subStage) {
                    if (isset($subStage['$project'])) {
                        $project = $subStage['$project'];
                    }
                }
            }
        }

        $this->assertNotNull($project);
        $this->assertSame(1, $project['comment']);
        $this->assertSame(1, $project['_id']);
    }

    /**
     * An aliased sort field resolves against the target collection.
     */
    public function testBuildPipelineAliasedSort(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $assoc = $articles->getAssociation('Comments');

        $pipeline = $assoc->buildPipeline(['sort' => ['Comments.created' => 'DESC']]);

        $sort = null;
        foreach ($pipeline as $stage) {
            foreach ($stage as $operator => $value) {
                if ($operator !== '$lookup' || !is_array($value)) {
                    continue;
                }
                foreach ($value['pipeline'] ?? [] as $subStage) {
                    if (isset($subStage['$sort'])) {
                        $sort = $subStage['$sort'];
                    }
                }
            }
        }

        $this->assertSame(['created' => -1], $sort);
    }

    /**
     * The `id` sort field resolves to the `_id` pipeline field.
     */
    public function testBuildPipelineIdSort(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $assoc = $articles->getAssociation('Comments');

        $pipeline = $assoc->buildPipeline(['sort' => ['id' => 'DESC']]);

        $sort = null;
        foreach ($pipeline as $stage) {
            foreach ($stage as $operator => $value) {
                if ($operator !== '$lookup' || !is_array($value)) {
                    continue;
                }
                foreach ($value['pipeline'] ?? [] as $subStage) {
                    if (isset($subStage['$sort'])) {
                        $sort = $subStage['$sort'];
                    }
                }
            }
        }

        $this->assertSame(['_id' => -1], $sort);
    }

    /**
     * The default row value exposes the association property.
     */
    public function testDefaultRowValue(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasOne('Comments');

        $assoc = $articles->getAssociation('Comments');

        $this->assertSame(['title' => 'x', 'comment' => null], $assoc->defaultRowValue(['title' => 'x'], true));
    }

    /**
     * An invalid document class raises in the constructor.
     */
    public function testConstructInvalidDocumentClass(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The entity class must extend Document.');
        new HasOne('BadDoc', $articles, ['documentClass' => stdClass::class]);
    }

    /**
     * An already registered target resolves without rebuilding config.
     */
    public function testGetTargetExistingRegistration(): void
    {
        $locator = $this->getCollectionLocator();
        $expected = $locator->get('Comments');
        $articles = $locator->get('Articles');
        $articles->hasMany('Comments');

        $assoc = $articles->getAssociation('Comments');

        $this->assertSame($expected, $assoc->getTarget());
        $this->assertSame($expected, $assoc->getTarget());
    }

    /**
     * A plugin class name resolves through the plugin registry alias.
     */
    public function testGetTargetPluginClassName(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('TestPlugin.Comments', ['className' => 'TestPlugin.Comments']);

        $assoc = $articles->getAssociation('Comments');

        $this->assertInstanceOf(
            PluginCommentsCollection::class,
            $assoc->getTarget(),
        );
    }

    /**
     * A conflicting target class name raises when the alias is taken.
     */
    public function testGetTargetClassMismatch(): void
    {
        $locator = $this->getCollectionLocator();
        $locator->get('Comments');

        $articles = $locator->get('Articles');
        $articles->hasMany('Comments', ['className' => ArticlesCollection::class]);

        $assoc = $articles->getAssociation('Comments');

        $this->expectException(DatabaseException::class);
        $assoc->getTarget();
    }

    /**
     * A non-query formatter query falls back to the source query.
     */
    public function testFormatAssociationResultsFormatterQueryFallback(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $comments = $this->getCollectionLocator()->get('Comments');
        $articles->hasMany('Comments');
        $assoc = $articles->getAssociation('Comments');

        $query = $articles->find();
        $surrogate = $comments->find();
        $surrogate->formatResults(fn($results) => $results);

        $assoc->formatAssociationResults($query, $surrogate, [
            'propertyPath' => 'comments',
            'formatterQuery' => 'not-a-query',
        ]);

        $this->assertNotEmpty($query->getResultFormatters());
    }
}
