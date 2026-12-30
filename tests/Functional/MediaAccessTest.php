<?php

namespace App\Tests\Functional;

use App\Entity\Media;
use App\Entity\User;
use App\Repository\MediaRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class MediaAccessTest extends WebTestCase
{
    public function testGuestSeesOnlyTheirMedia(): void
    {
        [$client, $guest] = $this->createClientLoggedAs('invite+1@example.com');
        $titles = array_map(
            static fn (Media $media): string => $media->getTitle(),
            static::getContainer()->get(MediaRepository::class)->findBy(['user' => $guest], ['id' => 'ASC']),
        );

        $crawler = $client->request('GET', '/admin/media');

        self::assertResponseIsSuccessful();
        self::assertNotEmpty($titles);
        self::assertSame($titles, $crawler->filter('tbody tr td:nth-child(2)')->each(static fn ($td): string => $td->text()));
    }

    public function testInaSeesTheMediaOfAllUsers(): void
    {
        [$client] = $this->createClientLoggedAs('ina@zaoui.com');
        $repository = static::getContainer()->get(MediaRepository::class);
        $guest = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'invite+1@example.com']);

        $client->request('GET', '/admin/media');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(min(25, $repository->count([])), 'tbody tr');
        self::assertAnySelectorTextSame('tbody td', $guest->getName());
    }

    public function testGuestAddsMediaToTheirAccount(): void
    {
        [$client, $guest] = $this->createClientLoggedAs('invite+1@example.com');
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');
        $upload = sys_get_temp_dir().'/guest-upload.jpg';
        copy("$projectDir/fixtures/images/01.jpg", $upload);

        $client->request('GET', '/admin/media/add');
        self::assertSelectorNotExists('[name="media[user]"]');
        self::assertSelectorNotExists('[name="media[album]"]');
        $client->submitForm('Ajouter', [
            'media[title]' => 'Guest upload',
            'media[file]' => $upload,
        ]);

        self::assertResponseRedirects('/admin/media');
        $media = static::getContainer()->get(MediaRepository::class)->findOneBy(['title' => 'Guest upload']);
        self::assertSame($guest->getId(), $media->getUser()->getId());
        self::assertNull($media->getAlbum());

        $this->deleteFromList($client, $media->getId());
    }

    public function testGuestDeletesTheirMedia(): void
    {
        [$client, $guest] = $this->createClientLoggedAs('invite+2@example.com');
        $media = static::getContainer()->get(MediaRepository::class)->findOneBy(['user' => $guest]);
        $id = $media->getId();

        $this->deleteFromList($client, $id);

        self::assertResponseRedirects('/admin/media');
        self::assertNull(static::getContainer()->get(MediaRepository::class)->find($id));
    }

    public function testGuestCannotDeleteTheMediaOfAnotherUser(): void
    {
        [$client] = $this->createClientLoggedAs('invite+1@example.com');
        $other = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'invite+3@example.com']);
        $media = static::getContainer()->get(MediaRepository::class)->findOneBy(['user' => $other]);
        $file = static::getContainer()->getParameter('kernel.project_dir')."/public/{$media->getPath()}";

        // The token is valid: only the owner of the media can cause the 403.
        $token = $client->request('GET', '/admin/media')->filter('input[name="_token"]')->attr('value');
        $client->request('POST', '/admin/media/delete/'.$media->getId(), ['_token' => $token]);

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull(static::getContainer()->get(MediaRepository::class)->find($media->getId()));
        self::assertFileExists($file);
    }

    public function testInaDeletesTheMediaOfAGuest(): void
    {
        [$client] = $this->createClientLoggedAs('ina@zaoui.com');
        $guest = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'invite+4@example.com']);
        $media = static::getContainer()->get(MediaRepository::class)->findOneBy(['user' => $guest]);
        $id = $media->getId();

        $this->deleteFromList($client, $id);

        self::assertResponseRedirects('/admin/media');
        self::assertNull(static::getContainer()->get(MediaRepository::class)->find($id));
    }

    private function deleteFromList(KernelBrowser $client, int $id): void
    {
        $crawler = $client->request('GET', '/admin/media');
        $client->submit($crawler->filter("form[action=\"/admin/media/delete/$id\"]")->form());
    }

    /**
     * @return array{KernelBrowser, User}
     */
    private function createClientLoggedAs(string $email): array
    {
        $client = static::createClient();
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);

        return [$client->loginUser($user), $user];
    }
}
