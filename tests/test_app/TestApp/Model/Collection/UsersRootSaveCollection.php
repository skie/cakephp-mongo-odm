<?php
declare(strict_types=1);

namespace TestApp\Model\Collection;

use TestApp\Model\Document\Address;

/**
 * Users with an `append` root-save strategy on the addresses list (and an
 * ignored `append` strategy on the Profile embed) for the root-save tests.
 */
class UsersRootSaveCollection extends UsersCollection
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
            'saveStrategy' => 'append',
        ]);
        $this->embedOne('Profile', [
            'documentClass' => Address::class,
            'propertyName' => 'profile',
            'saveStrategy' => 'append',
        ]);
    }
}
