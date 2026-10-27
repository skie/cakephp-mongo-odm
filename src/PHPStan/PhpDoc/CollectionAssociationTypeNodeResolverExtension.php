<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\PhpDoc;

use Crustum\Mongo\ODM\Association;
use Crustum\Mongo\ODM\Association\BelongsTo;
use Crustum\Mongo\ODM\Association\BelongsToMany;
use Crustum\Mongo\ODM\Association\EmbedMany;
use Crustum\Mongo\ODM\Association\EmbedOne;
use Crustum\Mongo\ODM\Association\HasMany;
use Crustum\Mongo\ODM\Association\HasOne;
use PHPStan\Analyser\NameScope;
use PHPStan\PhpDoc\TypeNodeResolver;
use PHPStan\PhpDoc\TypeNodeResolverAwareExtension;
use PHPStan\PhpDoc\TypeNodeResolverExtension;
use PHPStan\PhpDocParser\Ast\Type\IntersectionTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\Type;

/**
 * Fix intersection association phpDoc to correct generic object type, ex:
 *
 * Change `\Crustum\Mongo\ODM\Association\BelongsTo&\App\Model\Collection\UsersCollection`
 * to `\Crustum\Mongo\ODM\Association\BelongsTo<\App\Model\Collection\UsersCollection>`
 *
 * The intersection type is considered invalid (NeverType) by PHPStan.
 * Returns null for ORM intersections so the upstream resolver stays in charge.
 */
class CollectionAssociationTypeNodeResolverExtension implements TypeNodeResolverExtension, TypeNodeResolverAwareExtension
{
    private TypeNodeResolver $typeNodeResolver;

    /**
     * @var array<string>
     */
    protected array $associationTypes = [
        BelongsTo::class,
        BelongsToMany::class,
        HasMany::class,
        HasOne::class,
        EmbedOne::class,
        EmbedMany::class,
        Association::class,
    ];

    /**
     * @inheritDoc
     */
    public function setTypeNodeResolver(TypeNodeResolver $typeNodeResolver): void
    {
        $this->typeNodeResolver = $typeNodeResolver;
    }

    /**
     * @inheritDoc
     */
    public function resolve(TypeNode $typeNode, NameScope $nameScope): ?Type
    {
        if (!$typeNode instanceof IntersectionTypeNode) {
            return null;
        }

        $types = $this->typeNodeResolver->resolveMultiple($typeNode->types, $nameScope);
        $config = [
            'association' => null,
            'collection' => null,
        ];
        foreach ($types as $type) {
            if (!$type->isObject()->yes()) {
                continue;
            }

            $className = $type->getObjectClassNames()[0] ?? null;
            if ($className === null) {
                continue;
            }

            if (!$config['association'] instanceof Type && in_array($className, $this->associationTypes, true)) {
                $config['association'] = $type;
            } elseif (!$config['collection'] instanceof Type && str_ends_with($className, 'Collection')) {
                $config['collection'] = $type;
            }
        }

        if ($config['collection'] instanceof Type && $config['association'] instanceof Type) {
            return new GenericObjectType(
                $config['association']->getObjectClassNames()[0],
                [$config['collection']],
            );
        }

        return null;
    }
}
