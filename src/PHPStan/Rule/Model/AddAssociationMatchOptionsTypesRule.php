<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Rule\Model;

use Crustum\Mongo\ODM\Association\BelongsTo;
use Crustum\Mongo\ODM\Association\BelongsToMany;
use Crustum\Mongo\ODM\Association\EmbedMany;
use Crustum\Mongo\ODM\Association\EmbedOne;
use Crustum\Mongo\ODM\Association\HasMany;
use Crustum\Mongo\ODM\Association\HasOne;
use Crustum\Mongo\ODM\AssociationCollection;
use Crustum\Mongo\PHPStan\Rule\Traits\ParseClassNameFromArgTrait;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Rules\RuleLevelHelper;
use PHPStan\Type\ObjectType;
use PHPStan\Type\VerbosityLevel;

/**
 * @implements \PHPStan\Rules\Rule<\PhpParser\Node\Expr\MethodCall>
 */
class AddAssociationMatchOptionsTypesRule implements Rule
{
    use ParseClassNameFromArgTrait;

    /**
     * @var \PHPStan\Rules\RuleLevelHelper
     */
    private RuleLevelHelper $ruleLevelHelper;

    /**
     * @param \PHPStan\Rules\RuleLevelHelper $ruleLevelHelper
     */
    public function __construct(RuleLevelHelper $ruleLevelHelper)
    {
        $this->ruleLevelHelper = $ruleLevelHelper;
    }

    /**
     * @var array<string, string>
     */
    protected array $collectionSourceMethods = [
        'belongsTo' => BelongsTo::class,
        'belongsToMany' => BelongsToMany::class,
        'hasMany' => HasMany::class,
        'hasOne' => HasOne::class,
        'embedOne' => EmbedOne::class,
        'embedMany' => EmbedMany::class,
    ];

    /**
     * @inheritDoc
     */
    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /**
     * @inheritDoc
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $args = $node->getArgs();
        if (!$node->name instanceof Identifier) {
            return [];
        }

        $reference = $scope->getType($node->var)->getReferencedClasses()[0] ?? null;
        if ($reference === null) {
            return [];
        }

        $details = $this->getDetails($reference, $node->name->name, $args);
        if ($details === null || $details['type'] === null) {
            return [];
        }

        if (
            $details['options'] === null
            || !$details['options']->value instanceof Array_
        ) {
            return [];
        }

        $properties = $this->getPropertiesTypeCheck($details['type']);
        $errors = [];
        foreach ($details['options']->value->items as $item) {
            if (!$item->key instanceof String_) {
                continue;
            }

            if (!array_key_exists($item->key->value, $properties)) {
                $errors[] = RuleErrorBuilder::message(sprintf(
                    'Call to %s::%s with unknown option "%s".',
                    $reference,
                    $node->name->name,
                    $item->key->value,
                ))
                    ->identifier('mongo.addAssociationWithValidOption.unknownOption')
                    ->build();
                continue;
            }

            $property = $properties[$item->key->value];
            if ($property === null) {
                continue;
            }

            $error = $this->processPropertyTypeCheck(
                $details,
                $property,
                $item,
                $scope,
            );
            if ($error instanceof IdentifierRuleError) {
                $errors[] = $error;
            }
        }

        return $errors;
    }

    /**
     * @param string $reference
     * @param string $methodName
     * @param array<\PhpParser\Node\Arg> $args
     * @return array{'alias': ?string, 'options': ?\PhpParser\Node\Arg, 'type': ?string, 'reference': string, 'methodName': string}|null
     */
    protected function getDetails(string $reference, string $methodName, array $args): ?array
    {
        if (
            $reference === AssociationCollection::class
            && $methodName === 'load'
            && isset($args[0])
        ) {
            return [
                'alias' => isset($args[1]) ? $this->parseClassNameFromExprTrait($args[1]->value) : null,
                'options' => $args[3] ?? null,
                'type' => $this->parseClassNameFromExprTrait($args[0]->value),
                'reference' => $reference,
                'methodName' => $methodName,
            ];
        }

        if (str_ends_with($reference, 'Collection')) {
            return [
                'alias' => isset($args[0]) ? $this->parseClassNameFromExprTrait($args[0]->value) : null,
                'options' => $args[1] ?? null,
                'type' => $this->collectionSourceMethods[$methodName] ?? null,
                'reference' => $reference,
                'methodName' => $methodName,
            ];
        }

        return null;
    }

    /**
     * @param array{'alias': ?string, 'options': ?\PhpParser\Node\Arg, 'type': string, 'reference': string, 'methodName': string} $details
     * @param string $property
     * @param \PhpParser\Node\ArrayItem $item
     * @param \PHPStan\Analyser\Scope $scope
     * @throws \PHPStan\Reflection\MissingPropertyFromReflectionException
     * @throws \PHPStan\ShouldNotHappenException
     */
    protected function processPropertyTypeCheck(
        array $details,
        string $property,
        ArrayItem $item,
        Scope $scope,
    ): ?IdentifierRuleError {
        $object = new ObjectType($details['type']);
        $classReflection = $object->getClassReflection();
        assert($classReflection instanceof ClassReflection);
        if (!$classReflection->hasNativeProperty($property)) {
            return null;
        }

        $propertyType = $classReflection
            ->getNativeProperty($property)
            ->getWritableType();
        $assignedValueType = $scope->getType($item->value);
        $accepts = $this->ruleLevelHelper->accepts($propertyType, $assignedValueType, true);
        if ($accepts->result) {
            return null;
        }

        assert($item->key instanceof String_);
        $propertyDescription = sprintf(
            'Call to %s::%s with option "%s"',
            $details['reference'],
            $details['methodName'],
            $item->key->value,
        );
        $verbosityLevel = VerbosityLevel::getRecommendedLevelByType($propertyType, $assignedValueType);

        return RuleErrorBuilder::message(
            sprintf(
                '%s (%s) does not accept %s.',
                $propertyDescription,
                $propertyType->describe($verbosityLevel),
                $assignedValueType->describe($verbosityLevel),
            ),
        )
            ->acceptsReasonsTip($accepts->reasons)
            ->identifier('mongo.addAssociationWithValidOption.invalidType')
            ->build();
    }

    /**
     * Maps option names to association property names. A null property means
     * the option is known but handled via setter (no property type to check).
     *
     * @param string $type
     * @return array<string, string|null>
     */
    protected function getPropertiesTypeCheck(string $type): array
    {
        $properties = [
            'cascadeCallbacks' => 'cascadeCallbacks',
            'className' => 'className',
            'conditions' => 'conditions',
            'dependent' => 'dependent',
            'finder' => 'finder',
            'bindingKey' => 'bindingKey',
            'foreignKey' => 'foreignKey',
            'joinType' => 'joinType',
            'propertyName' => 'propertyName',
            'strategy' => 'strategy',
            'documentClass' => 'documentClass',
            'onDelete' => 'onDelete',
            'target' => null,
            'collectionLocator' => null,
        ];
        if ($type === BelongsToMany::class) {
            $properties['targetForeignKey'] = 'targetForeignKey';
            $properties['joinForeignKey'] = 'joinForeignKey';
            $properties['junctionCollectionName'] = 'junctionCollectionName';
            $properties['junctionProperty'] = 'junctionProperty';
            $properties['through'] = 'through';
            $properties['saveStrategy'] = 'saveStrategy';
            $properties['sort'] = null;
        }

        if ($type === HasMany::class) {
            $properties['saveStrategy'] = 'saveStrategy';
            $properties['sort'] = null;
        }

        if ($type === EmbedOne::class || $type === EmbedMany::class) {
            $properties['localKey'] = 'localKey';
            $properties['idField'] = 'idField';
            $properties['saveStrategy'] = 'saveStrategy';
            $properties['notSaved'] = 'notSaved';
        }

        return $properties;
    }
}
