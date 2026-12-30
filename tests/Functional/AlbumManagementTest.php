<?php

namespace App\Tests\Functional;

use App\Repository\AlbumRepository;
use App\Repository\UserRepository;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class AlbumManagementTest extends WebTestCase
{
    private KernelBrowser $client;
    private Connection $connection;

    /**
     * The rollback in tearDown() restores the fixtures. The kernel must not reboot between
     * two requests, because a reboot opens another connection.
     */
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'ina@zaoui.com']));
        $this->connection = static::getContainer()->get(Connection::class);
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();

        parent::tearDown();
    }

    public function testAlbumManagedByInaIsUpdatedInThePortfolio(): void
    {
        $this->client->request('GET', '/admin/album/add');
        $this->client->submitForm('Ajouter', ['album[name]' => 'Nouvel album']);
        self::assertResponseRedirects('/admin/album');
        $this->client->request('GET', '/portfolio');
        self::assertAnySelectorTextSame('main .btn', 'Nouvel album');

        $id = static::getContainer()->get(AlbumRepository::class)->findOneBy(['name' => 'Nouvel album'])->getId();
        $this->client->request('GET', "/admin/album/update/$id");
        $this->client->submitForm('Modifier', ['album[name]' => 'Album renommé']);
        self::assertResponseRedirects('/admin/album');
        $this->client->request('GET', "/portfolio/$id");
        self::assertSelectorTextSame('main .btn.active', 'Album renommé');

        $this->deleteFromList($id);
        self::assertResponseRedirects('/admin/album');
        $this->client->request('GET', '/portfolio');
        self::assertSelectorTextNotContains('main', 'Album renommé');
        self::assertNull(static::getContainer()->get(AlbumRepository::class)->find($id));
    }

    #[DataProvider('provideUnknownAlbumUrls')]
    public function testUnknownAlbumIsNotFound(string $method, string $url): void
    {
        $this->client->request($method, $url);

        self::assertResponseStatusCodeSame(404);
    }

    public static function provideUnknownAlbumUrls(): iterable
    {
        yield 'update' => ['GET', '/admin/album/update/999999'];
        yield 'delete' => ['POST', '/admin/album/delete/999999'];
    }

    public function testAlbumWithoutNameIsRejected(): void
    {
        $this->client->request('GET', '/admin/album/add');
        $this->client->submitForm('Ajouter', ['album[name]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Le nom est obligatoire.');
    }

    public function testAlbumNameCannotBeRemoved(): void
    {
        $album = static::getContainer()->get(AlbumRepository::class)->findOneBy(['name' => 'Album vide']);

        $this->client->request('GET', '/admin/album/update/'.$album->getId());
        $this->client->submitForm('Modifier', ['album[name]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Album vide', $this->connection->fetchOne('SELECT name FROM album WHERE id = ?', [$album->getId()]));
    }

    public function testDeletingAnAlbumKeepsItsMedia(): void
    {
        $album = static::getContainer()->get(AlbumRepository::class)->findOneBy(['name' => 'Paysages']);
        $medias = 'SELECT album_id FROM media WHERE title IN (\'Paysages 1\', \'Paysages 2\')';

        $this->deleteFromList($album->getId());

        self::assertResponseRedirects('/admin/album');
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM album WHERE name = ?', ['Paysages']));
        self::assertSame([null, null], $this->connection->fetchFirstColumn($medias));
    }

    /**
     * A link on another site must not be able to delete an album.
     */
    public function testDeletingWithGetIsNotAllowed(): void
    {
        $album = static::getContainer()->get(AlbumRepository::class)->findOneBy(['name' => 'Album vide']);

        $this->client->request('GET', '/admin/album/delete/'.$album->getId());

        self::assertResponseStatusCodeSame(405);
    }

    public function testDeletingRequiresAValidCsrfToken(): void
    {
        $album = static::getContainer()->get(AlbumRepository::class)->findOneBy(['name' => 'Album vide']);

        $this->client->request('POST', '/admin/album/delete/'.$album->getId(), ['_token' => 'invalid']);

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull(static::getContainer()->get(AlbumRepository::class)->findOneBy(['name' => 'Album vide']));
    }

    private function deleteFromList(int $id): void
    {
        $crawler = $this->client->request('GET', '/admin/album');
        $this->client->submit($crawler->filter("form[action=\"/admin/album/delete/$id\"]")->form());
    }
}
