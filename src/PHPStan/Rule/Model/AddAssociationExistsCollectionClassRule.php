<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Rule\Model;

use Crustum\Mongo\ODM\AssociationCollection;
use Crustum\Mongo\PHPStan\Rule\LoadObjectExistsMongoClassRule;
use Crustum\Mongo\PHPStan\Utility\MongoNameRegistry;
use Crustum\Mongo\PHPStan\Visitor\AddAssociationSetClassNameVisitor;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;

class AddAssociationExistsCollectionClassRule extends LoadObjectExistsMongoClassRule
{
    /**
     * @var string
     */
    protected string $identifier = 'mongo.addAssociation.existClass';

    /**
     * @var array<string>
     */
    protected array $collectionSourceMethods = [
        'belongsTo',
        'belongsToMany',
        'hasMany',
        'hasOne',
        'embedOne',
        'embedMany',
    ];

    /**
     * @var array<string>
     */
    protected array $associationCollectionMethods = ['load'];

    private readonly MongoNameRegistry $mongoNameRegistry;

    /**
     * @param \Crustum\Mongo\PHPStan\Utility\MongoNameRegistry|null $mongoNameRegistry
     */
    public function __construct(?MongoNameRegistry $mongoNameRegistry = null)
    {
        $this->mongoNameRegistry = $mongoNameRegistry ?? MongoNameRegistry::instance();
    }

    /**
     * @inheritDoc
     */
    protected function getTargetClassName(string $name): ?string
    {
        return $this->mongoNameRegistry->getCollectionClassName($name);
    }

    /**
     * @inheritDoc
     */
    protected function getDetails(string $reference, array $args): ?array
    {
        if ($reference === AssociationCollection::class) {
            return [
                'alias' => $args[1] ?? null,
                'options' => $args[3] ?? null,
                'sourceMethods' => $this->associationCollectionMethods,
            ];
        }

        if (str_ends_with($reference, 'Collection')) {
            return [
                'alias' => $args[0] ?? null,
                'options' => $args[1] ?? null,
                'sourceMethods' => $this->collectionSourceMethods,
            ];
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    protected function getInputClassNameFromNode(MethodCall $node): ?string
    {
        $setClassNameValue = $node->getAttribute(AddAssociationSetClassNameVisitor::ATTRIBUTE_NAME);
        if ($setClassNameValue instanceof Expr) {
            return $this->parseClassNameFromExprTrait($setClassNameValue);
        }

        return null;
    }
}
