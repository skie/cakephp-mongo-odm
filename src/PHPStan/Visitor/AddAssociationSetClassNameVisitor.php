<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Visitor;

use Crustum\Mongo\PHPStan\Rule\Traits\ParseClassNameFromArgTrait;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\NodeVisitorAbstract;

class AddAssociationSetClassNameVisitor extends NodeVisitorAbstract
{
    use ParseClassNameFromArgTrait;

    public const ATTRIBUTE_NAME = 'addAssociationVisitorOptions';

    /**
     * @param \PhpParser\Node\Expr|null $optionsSet
     */
    public function __construct(protected ?Expr $optionsSet = null)
    {
    }

    /**
     * @param array<\PhpParser\Node> $nodes
     * @return array<\PhpParser\Node>|null
     */
    public function beforeTraverse(array $nodes): ?array
    {
        $this->optionsSet = null;

        return null;
    }

    /**
     * @param \PhpParser\Node $node
     */
    public function enterNode(Node $node): ?Node
    {
        if (!$node instanceof MethodCall || !$node->name instanceof Identifier) {
            return null;
        }

        if (!$this->optionsSet instanceof Expr && $node->name->name === 'setClassName') {
            $arg = $node->args[0] ?? null;
            $this->optionsSet = $arg instanceof Arg ? $arg->value : null;
        }

        if (
            in_array(
                $node->name->name,
                ['load', 'belongsTo', 'belongsToMany', 'hasOne', 'hasMany', 'embedOne', 'embedMany'],
                true,
            )
        ) {
            $node->setAttribute(self::ATTRIBUTE_NAME, $this->optionsSet);
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public function leaveNode(Node $node)
    {
        $this->optionsSet = null;

        return null;
    }
}
