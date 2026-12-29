<?php

namespace App\Tests\Functional;

use App\Repository\AlbumRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class AlbumManagementTest extends WebTestCase
{
    public function testAlbumManagedByInaIsUpdatedInThePortfolio(): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'ina@zaoui.com']));

        $client->request('GET', '/admin/album/add');
        $client->submitForm('Ajouter', ['album[name]' => 'Nouvel album']);
        self::assertResponseRedirects('/admin/album');
        $client->request('GET', '/portfolio');
        self::assertAnySelectorTextSame('main .btn', 'Nouvel album');

        $id = static::getContainer()->get(AlbumRepository::class)->findOneBy(['name' => 'Nouvel album'])->getId();
        $client->request('GET', "/admin/album/update/$id");
        $client->submitForm('Modifier', ['album[name]' => 'Album renommé']);
        self::assertResponseRedirects('/admin/album');
        $client->request('GET', "/portfolio/$id");
        self::assertSelectorTextSame('main .btn.active', 'Album renommé');

        $client->request('GET', "/admin/album/delete/$id");
        self::assertResponseRedirects('/admin/album');
        $client->request('GET', '/portfolio');
        self::assertSelectorTextNotContains('main', 'Album renommé');
        self::assertNull(static::getContainer()->get(AlbumRepository::class)->find($id));
    }
}
