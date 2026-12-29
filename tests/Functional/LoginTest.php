<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class LoginTest extends WebTestCase
{
    public function testInaCanLogIn(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/media');
        $client->followRedirect();

        $client->submitForm('Connexion', ['_username' => 'ina@zaoui.com', '_password' => 'password']);

        self::assertResponseRedirects('http://localhost/admin/media');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testGuestCanLogIn(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');

        $client->submitForm('Connexion', ['_username' => 'invite+1@example.com', '_password' => 'password']);

        $client->request('GET', '/admin/media');
        self::assertResponseIsSuccessful();
    }

    /**
     * The users of the legacy backup have no password.
     */
    public function testUserWithoutPasswordIsRejected(): void
    {
        $client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $user = new User();
        $user->setName('Legacy guest');
        $user->setEmail('legacy@example.com');
        $user->setDescription(null);
        $entityManager->persist($user);
        $entityManager->flush();

        try {
            $client->request('GET', '/login');
            $client->submitForm('Connexion', ['_username' => 'legacy@example.com', '_password' => 'password']);

            self::assertResponseRedirects('http://localhost/login');
            $client->request('GET', '/admin/media');
            self::assertResponseRedirects('http://localhost/login');
        } finally {
            $entityManager->remove($entityManager->find(User::class, $user->getId()));
            $entityManager->flush();
        }
    }

    public function testWrongPasswordIsRejected(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');

        $client->submitForm('Connexion', ['_username' => 'ina@zaoui.com', '_password' => 'wrong']);

        self::assertResponseRedirects('http://localhost/login');
        $client->followRedirect();
        self::assertSelectorExists('.alert-danger');

        $client->request('GET', '/admin/media');
        self::assertResponseRedirects('http://localhost/login');
    }

    /**
     * A form on another site must not be able to log a visitor in.
     */
    public function testLoginFromAnotherSiteIsRejected(): void
    {
        $client = static::createClient();

        $token = $client->request('GET', '/login')->filter('input[name="_csrf_token"]')->attr('value');
        $client->request('POST', '/login', ['_username' => 'ina@zaoui.com', '_password' => 'password', '_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'https://other-site.example',
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
        ]);

        $client->request('GET', '/admin/media');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testUserLogsOutFromTheAdminMenu(): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'invite+1@example.com']));

        $client->request('GET', '/admin/media');
        $client->clickLink('Déconnexion');

        self::assertResponseRedirects('http://localhost/');
        $client->request('GET', '/admin/media');
        self::assertResponseRedirects('http://localhost/login');
    }

    /**
     * A link on another site must not be able to log a user out.
     */
    public function testLogoutFromAnotherSiteIsRejected(): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'invite+1@example.com']));

        $url = $client->request('GET', '/admin/media')->selectLink('Déconnexion')->attr('href');
        $client->request('GET', $url, server: [
            'HTTP_REFERER' => 'https://other-site.example/',
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
        ]);

        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/admin/media');
        self::assertResponseIsSuccessful();
    }
}
