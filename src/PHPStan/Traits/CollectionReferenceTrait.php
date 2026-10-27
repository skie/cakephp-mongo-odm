<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Traits;

use Crustum\Mongo\ODM\Association;
use Crustum\Mongo\ODM\Association\BelongsTo;
use Crustum\Mongo\ODM\Association\BelongsToMany;
use Crustum\Mongo\ODM\Association\EmbedMany;
use Crustum\Mongo\ODM\Association\EmbedOne;
use Crustum\Mongo\ODM\Association\HasMany;
use Crustum\Mongo\ODM\Association\HasOne;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;

/**
 * Extracts the target collection class from a call made on a collection or
 * on an association (where the first referenced class is the association
 * itself and the second is the target collection type).
 */
trait CollectionReferenceTrait
{
    /**
     * @var array<string>
     */
    protected array $associationsClasses = [
        Association::class,
        BelongsTo::class,
        BelongsToMany::class,
        HasMany::class,
        HasOne::class,
        EmbedOne::class,
        EmbedMany::class,
    ];

    /**
     * @param \PHPStan\Analyser\Scope $scope
     * @param \PhpParser\Node\Expr\MethodCall $methodCall
     */
    protected function getReferenceClass(Scope $scope, MethodCall $methodCall): ?string
    {
        $classes = $scope->getType($methodCall->var)->getReferencedClasses();
        if (!isset($classes[0])) {
            return null;
        }

        if (!in_array($classes[0], $this->associationsClasses, true)) {
            return $classes[0];
        }

        //We should have key 1 for associations, ex: BelongsTo<\App\Model\Collection\UsersCollection>

        return $classes[1] ?? null;
    }
}
