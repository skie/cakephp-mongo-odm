<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Rule\Model;

use Crustum\Mongo\ODM\AssociationCollection;

class CollectionGetMatchOptionsTypesRule extends OdmSelectQueryFindMatchOptionsTypesRule
{
    /**
     * @var array<string>
     */
    protected array $targetMethods = ['get'];

    /**
     * @inheritDoc
     */
    protected function getDetails(array $referenceClasses, string $methodName, array $args): ?array
    {
        $reference = $this->getReference($referenceClasses);
        if (
            $reference !== AssociationCollection::class
            && (str_ends_with($reference, 'Collection') || in_array($reference, $this->associationTypes, true))
        ) {
            $lastOptionPosition = 4;
            $options = $this->getOptions($args, $lastOptionPosition);

            return [
                'finder' => null,
                'options' => $options,
                'reference' => $reference,
                'methodName' => $methodName,
            ];
        }

        return null;
    }
}
