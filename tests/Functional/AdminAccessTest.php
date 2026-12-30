<?php

namespace App\Tests\Functional;

use App\Repository\AlbumRepository;
use App\Repository\UserRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class AdminAccessTest extends WebTestCase
{
    /**
     * Delete routes are included: anonymous users must be stopped before the controller runs.
     */
    #[DataProvider('provideProtectedUrls')]
    public function testAnonymousIsRedirectedToLogin(string $url, string $method = 'GET'): void
    {
        $client = static::createClient();
        $client->request($method, $url);

        self::assertResponseRedirects('http://localhost/login');
    }

    public static function provideProtectedUrls(): iterable
    {
        yield 'media list' => ['/admin/media'];
        yield 'media add' => ['/admin/media/add'];
        yield 'media delete' => ['/admin/media/delete/1', 'POST'];
        yield 'album list' => ['/admin/album'];
        yield 'album add' => ['/admin/album/add'];
        yield 'album update' => ['/admin/album/update/1'];
        yield 'album delete' => ['/admin/album/delete/1', 'POST'];
    }

    #[DataProvider('provideAdminPages')]
    public function testAdminPageIsSuccessfulForIna(string $url): void
    {
        $client = $this->createClientLoggedAsIna();
        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
    }

    public static function provideAdminPages(): iterable
    {
        yield 'media list' => ['/admin/media'];
        yield 'media add' => ['/admin/media/add'];
        yield 'album list' => ['/admin/album'];
        yield 'album add' => ['/admin/album/add'];
    }

    public function testAlbumUpdatePageIsSuccessfulForIna(): void
    {
        $client = $this->createClientLoggedAsIna();
        $album = static::getContainer()->get(AlbumRepository::class)->findOneBy([]);

        $client->request('GET', '/admin/album/update/'.$album->getId());

        self::assertResponseIsSuccessful();
    }

    #[DataProvider('provideAlbumUrls')]
    public function testGuestIsDeniedAlbumPages(string $url, string $method = 'GET'): void
    {
        $client = static::createClient();
        $guest = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'invite+1@example.com']);
        $album = static::getContainer()->get(AlbumRepository::class)->findOneBy([]);
        $client->loginUser($guest);

        $client->request($method, sprintf($url, $album->getId()));

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull(static::getContainer()->get(AlbumRepository::class)->find($album->getId()));
    }

    public static function provideAlbumUrls(): iterable
    {
        yield 'album list' => ['/admin/album'];
        yield 'album add' => ['/admin/album/add'];
        yield 'album update' => ['/admin/album/update/%d'];
        yield 'album delete' => ['/admin/album/delete/%d', 'POST'];
    }

    private function createClientLoggedAsIna(): KernelBrowser
    {
        $client = static::createClient();
        $ina = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'ina@zaoui.com']);

        return $client->loginUser($ina);
    }
}
