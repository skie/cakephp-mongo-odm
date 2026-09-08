<?php
declare(strict_types=1);

namespace TestApp\Model\Collection;

use TestApp\Model\Document\Address;

/**
 * Users with a never-persisted `profile` embed (`notSaved`) for the guard tests.
 */
class UsersNotSavedCollection extends UsersCollection
{
    /**
     * The collection name.
     *
     * @var string
     */
    protected ?string $collection = 'users_embedded';

    /**
     * @inheritDoc
     */
    #[\Override]
    public function initialize(array $config): void
    {
        $this->embedMany('Addresses', [
            'documentClass' => Address::class,
            'propertyName' => 'addresses',
        ]);
        $this->embedOne('Profile', [
            'documentClass' => Address::class,
            'propertyName' => 'profile',
            'notSaved' => true,
        ]);
    }
}
