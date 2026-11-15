<?php
declare(strict_types=1);

namespace TestApp\Model\MongoBehavior;

use Cake\Validation\Validator;
use Crustum\Mongo\ODM\Behavior;

/**
 * Description of ValidationBehavior
 */
class ValidationBehavior extends Behavior
{
    public function validationBehavior(Validator $validator): Validator
    {
        return $validator->add('name', 'behaviorRule', ['rule' => 'notBlank']);
    }

    /**
     * Test validation rule method.
     *
     * @param mixed $value The value to validate.
     * @param array $context The validation context.
     * @return bool
     */
    public function customValidationRule(mixed $value, array $context): bool
    {
        return false;
    }
}
