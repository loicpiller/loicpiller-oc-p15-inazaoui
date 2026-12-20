<?php

namespace App\Tests\Functional;

use App\Repository\AlbumRepository;
use App\Repository\UserRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class FrontTest extends WebTestCase
{
    #[DataProvider('providePages')]
    public function testPageIsSuccessful(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
    }

    public static function providePages(): iterable
    {
        yield 'home' => ['/'];
        yield 'guests' => ['/guests'];
        yield 'portfolio' => ['/portfolio'];
        yield 'about' => ['/about'];
        yield 'login' => ['/login'];
    }

    public function testGuestPageIsSuccessful(): void
    {
        $client = static::createClient();
        $guest = static::getContainer()->get(UserRepository::class)->findOneBy(['admin' => false]);

        $client->request('GET', '/guest/'.$guest->getId());

        self::assertResponseIsSuccessful();
    }

    public function testAlbumPageIsSuccessful(): void
    {
        $client = static::createClient();
        $album = static::getContainer()->get(AlbumRepository::class)->findOneBy([]);

        $client->request('GET', '/portfolio/'.$album->getId());

        self::assertResponseIsSuccessful();
    }
}
