<?php

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class LoginTest extends WebTestCase
{
    public function testInaCanLogIn(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/media');
        $client->followRedirect();

        $client->submitForm('Connexion', ['_username' => 'ina', '_password' => 'password']);

        self::assertResponseRedirects('http://localhost/admin/media');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testWrongPasswordIsRejected(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');

        $client->submitForm('Connexion', ['_username' => 'ina', '_password' => 'wrong']);

        self::assertResponseRedirects('http://localhost/login');
        $client->followRedirect();
        self::assertSelectorExists('.alert-danger');

        $client->request('GET', '/admin/media');
        self::assertResponseRedirects('http://localhost/login');
    }
}
