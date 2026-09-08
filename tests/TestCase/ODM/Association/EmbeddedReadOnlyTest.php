<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Document;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use InvalidArgumentException;
use TestApp\Model\Collection\UsersEmbeddedCollection;

/**
 * Tests the query-level `readOnly` never-save guard.
 *
 * Documents hydrated from a `readOnly()` query carry the `markReadOnly()` flag
 * (`ResultSet` marks the root document) and every persistence path into them
 * throws instead of writing — the explicit guard for projected reads
 * (Doctrine `Query::setReadOnly()` parity). Deleting the whole stored document
 * stays allowed: it never relies on in-memory completeness.
 */
class EmbeddedReadOnlyTest extends TestCase
{
    /**
     * Mongo fixtures.
     *
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crustum/Mongo.UsersEmbedded',
    ];

    /**
     * Resolves the Users collection under a dedicated locator alias.
     *
     * @param string $alias Locator alias.
     * @return \Crustum\Mongo\ODM\BaseCollection
     */
    protected function users(string $alias = 'UsersReadOnly'): BaseCollection
    {
        return $this->getCollectionLocator()->get($alias, [
            'className' => UsersEmbeddedCollection::class,
        ]);
    }

    /**
     * Tests that only `readOnly()` queries mark their documents read-only.
     *
     * @return void
     */
    public function testReadOnlyQueryMarksDocument(): void
    {
        $users = $this->users();

        $plain = $users->find()->where(['username' => 'mariano'])->first();
        $this->assertInstanceOf(Document::class, $plain);
        $this->assertFalse($plain->isReadOnly());

        $readable = $users->find()->readOnly()->where(['username' => 'mariano'])->first();
        $this->assertInstanceOf(Document::class, $readable);
        $this->assertTrue($readable->isReadOnly());
    }

    /**
     * Tests that saving a projected read-only document throws and writes nothing.
     *
     * @return void
     */
    public function testProjectedReadOnlyDocumentCannotBeSaved(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->select(['_id', 'username'])
            ->readOnly()
            ->where(['username' => 'mariano'])
            ->first();

        $this->assertTrue($user->isReadOnly());
        $user->set('username', 'mariano2');

        try {
            $users->save($user);
            $this->fail('Saving a read-only document should throw.');
        } catch (InvalidArgumentException) {
        }

        $loaded = $users->get('000000000000000000000001');
        $this->assertSame('mariano', $loaded->get('username'));
        $this->assertCount(2, $loaded->get('addresses'));
        $this->assertSame('NYC', $loaded->get('profile')['city']);
    }

    /**
     * Tests that a child save into a read-only root throws and writes nothing.
     *
     * @return void
     */
    public function testChildSaveIntoReadOnlyRootThrows(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->contain(['Addresses'])
            ->readOnly()
            ->where(['username' => 'mariano'])
            ->first();

        $address = $user->get('addresses')[0];
        $this->assertInstanceOf(Document::class, $address);
        $address->set('city', 'Boston');

        try {
            $users->save($address);
            $this->fail('Saving a child of a read-only root should throw.');
        } catch (InvalidArgumentException) {
        }

        $loaded = $users->get('000000000000000000000001');
        $this->assertSame('NYC', $loaded->get('addresses')[0]['city']);
        $this->assertSame('mariano', $loaded->get('username'));
    }
}
