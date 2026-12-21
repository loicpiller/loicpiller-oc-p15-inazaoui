<?php

namespace App\Tests\Functional;

use App\Entity\Album;
use App\Entity\Media;
use App\Entity\User;
use App\Repository\AlbumRepository;
use App\Repository\MediaRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * The tests create their own guests and remove them at the end, so that the
 * fixtures used by the other tests stay the same.
 */
class GuestManagementTest extends WebTestCase
{
    private KernelBrowser $client;

    /**
     * @var string[]
     */
    private array $createdEmails = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    protected function tearDown(): void
    {
        $entityManager = $this->entityManager();
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');

        foreach ($this->createdEmails as $email) {
            $guest = $this->userRepository()->findOneBy(['email' => $email]);
            if (null === $guest) {
                continue;
            }
            foreach ($guest->getMedias() as $media) {
                @unlink("$projectDir/public/{$media->getPath()}");
            }
            $entityManager->remove($guest);
        }
        $entityManager->flush();

        parent::tearDown();
    }

    public function testInaSeesAllGuestsWithTheirMediaCountAndAccess(): void
    {
        $blocked = $this->createGuest('blocked-listed@example.com', blocked: true, medias: 2);
        $this->loginAsIna();

        $this->client->request('GET', '/admin/guest');

        self::assertResponseIsSuccessful();
        $guestCount = $this->userRepository()->count(['admin' => false]);
        self::assertSelectorCount($guestCount, 'tbody tr[data-guest]');
        self::assertSelectorNotExists('tbody tr[data-guest="ina@zaoui.com"]');
        self::assertSelectorTextContains('tr[data-guest="invite+1@example.com"]', 'Actif');
        self::assertSelectorTextContains('tr[data-guest="blocked-listed@example.com"]', 'Bloqué');
        self::assertSelectorTextSame('tr[data-guest="blocked-listed@example.com"] td:nth-child(4)', '2');
        self::assertSelectorExists(sprintf('tr[data-guest="blocked-listed@example.com"] input[name="ids[]"][value="%d"]', $blocked->getId()));
    }

    public function testAdminMenuLinksToTheGuestPage(): void
    {
        $this->loginAsIna();

        $crawler = $this->client->request('GET', '/admin/media');

        self::assertSame('/admin/guest', $crawler->selectLink('Invités')->attr('href'));
    }

    public function testInaAddsAGuestWhoCanLogIn(): void
    {
        $this->createdEmails[] = 'new-guest@example.com';
        $this->loginAsIna();

        $this->client->request('GET', '/admin/guest/add');
        $this->client->submitForm('Ajouter', [
            'guest[name]' => 'Nouvel invité',
            'guest[email]' => 'new-guest@example.com',
            'guest[description]' => 'Photographe de rue.',
            'guest[plainPassword]' => 'secret-password',
        ]);

        self::assertResponseRedirects('/admin/guest');
        $guest = $this->userRepository()->findOneBy(['email' => 'new-guest@example.com']);
        self::assertNotNull($guest);
        self::assertSame('Nouvel invité', $guest->getName());
        self::assertSame('Photographe de rue.', $guest->getDescription());
        self::assertFalse($guest->isAdmin());
        self::assertFalse($guest->isBlocked());
        self::assertNotSame('secret-password', $guest->getPassword());

        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Nouvel invité');

        $this->assertLoginSucceeds('new-guest@example.com', 'secret-password');
    }

    #[DataProvider('provideInvalidGuests')]
    public function testAddingAnInvalidGuestIsRejected(array $fields, string $error): void
    {
        $this->loginAsIna();
        $count = $this->userRepository()->count([]);

        $this->client->request('GET', '/admin/guest/add');
        $this->client->submitForm('Ajouter', $fields + [
            'guest[name]' => 'Invalid guest',
            'guest[email]' => 'invalid-guest@example.com',
            'guest[plainPassword]' => 'secret-password',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', $error);
        self::assertSame($count, $this->userRepository()->count([]));
    }

    public static function provideInvalidGuests(): iterable
    {
        yield 'email already used' => [['guest[email]' => 'invite+1@example.com'], 'Cet email est déjà utilisé.'];
        yield 'invalid email' => [['guest[email]' => 'not-an-email'], 'L\'email n\'est pas valide.'];
        yield 'no name' => [['guest[name]' => ''], 'Le nom est obligatoire.'];
        yield 'no password' => [['guest[plainPassword]' => ''], 'Le mot de passe est obligatoire.'];
        yield 'short password' => [['guest[plainPassword]' => 'short'], 'Le mot de passe doit contenir au moins 8 caractères.'];
    }

    public function testInaBlocksAGuest(): void
    {
        $guest = $this->createGuest('to-block@example.com');
        $other = $this->createGuest('not-blocked@example.com');
        $this->loginAsIna();

        $crawler = $this->client->request('GET', '/admin/guest');
        $this->client->submit(
            $crawler->filter('tr[data-guest="to-block@example.com"]')->selectButton('Bloquer')->form()
        );

        self::assertResponseRedirects('/admin/guest');
        self::assertTrue($this->reload($guest)->isBlocked());
        self::assertFalse($this->reload($other)->isBlocked());
        $this->client->followRedirect();
        self::assertSelectorTextContains('tr[data-guest="to-block@example.com"]', 'Bloqué');
    }

    public function testInaRevokesTheAccessOfTheSelectedGuests(): void
    {
        $first = $this->createGuest('selected-1@example.com');
        $second = $this->createGuest('selected-2@example.com');
        $notSelected = $this->createGuest('not-selected@example.com');
        $this->loginAsIna();

        $crawler = $this->client->request('GET', '/admin/guest');
        $form = $crawler->selectButton('Révoquer l\'accès de la sélection')->form();
        $form['ids'][$this->checkboxIndex($crawler, $first)]->tick();
        $form['ids'][$this->checkboxIndex($crawler, $second)]->tick();
        $this->client->submit($form);

        self::assertResponseRedirects('/admin/guest');
        self::assertTrue($this->reload($first)->isBlocked());
        self::assertTrue($this->reload($second)->isBlocked());
        self::assertFalse($this->reload($notSelected)->isBlocked());
    }

    public function testInaRestoresTheAccessOfABlockedGuest(): void
    {
        $guest = $this->createGuest('to-restore@example.com', blocked: true);
        $this->loginAsIna();

        $crawler = $this->client->request('GET', '/admin/guest');
        $this->client->submit(
            $crawler->filter('tr[data-guest="to-restore@example.com"]')->selectButton('Débloquer')->form()
        );

        self::assertFalse($this->reload($guest)->isBlocked());
        $this->assertLoginSucceeds('to-restore@example.com', 'password');
    }

    public function testRevokingWithoutSelectionChangesNothing(): void
    {
        $this->loginAsIna();
        $blocked = $this->userRepository()->count(['blocked' => true]);

        $crawler = $this->client->request('GET', '/admin/guest');
        $this->client->submit($crawler->selectButton('Révoquer l\'accès de la sélection')->form());

        self::assertResponseRedirects('/admin/guest');
        self::assertSame($blocked, $this->userRepository()->count(['blocked' => true]));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-warning', 'Aucun invité sélectionné.');
    }

    public function testInaCannotBlockHerself(): void
    {
        $ina = $this->loginAsIna();

        $this->client->request('POST', '/admin/guest/access', [
            '_token' => $this->accessCsrfToken(),
            'access' => 'revoke',
            'ids' => [$ina->getId()],
        ]);

        self::assertResponseRedirects('/admin/guest');
        self::assertFalse($this->reload($ina)->isBlocked());
    }

    public function testBlockingRequiresAValidCsrfToken(): void
    {
        $guest = $this->createGuest('csrf-block@example.com');
        $this->loginAsIna();

        $this->client->request('POST', '/admin/guest/access', [
            '_token' => 'invalid',
            'access' => 'revoke',
            'ids' => [$guest->getId()],
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->reload($guest)->isBlocked());
    }

    public function testBlockedGuestCannotLogIn(): void
    {
        $this->createGuest('blocked-login@example.com', blocked: true);

        $this->client->request('GET', '/login');
        $this->client->submitForm('Connexion', ['_username' => 'blocked-login@example.com', '_password' => 'password']);

        self::assertResponseRedirects('http://localhost/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Votre accès a été révoqué.');
        $this->client->request('GET', '/admin/media');
        self::assertResponseRedirects('http://localhost/login');
    }

    /**
     * The status is checked after the password: a wrong password does not tell that the account is blocked.
     */
    public function testBlockedStatusIsNotShownWithAWrongPassword(): void
    {
        $this->createGuest('blocked-wrong-password@example.com', blocked: true);

        $this->client->request('GET', '/login');
        $this->client->submitForm('Connexion', ['_username' => 'blocked-wrong-password@example.com', '_password' => 'wrong']);
        $this->client->followRedirect();

        self::assertSelectorTextNotContains('.alert-danger', 'révoqué');
    }

    public function testLoggedInGuestIsLoggedOutWhenBlocked(): void
    {
        $guest = $this->createGuest('logged-in@example.com');
        $this->client->loginUser($guest);
        $this->client->request('GET', '/admin/media');
        self::assertResponseIsSuccessful();

        $guest->setBlocked(true);
        $this->entityManager()->flush();

        $this->client->request('GET', '/admin/media');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testMediaOfBlockedGuestAreHiddenFromThePublicPages(): void
    {
        $album = static::getContainer()->get(AlbumRepository::class)->findOneBy([], ['id' => 'ASC']);
        $blocked = $this->createGuest('hidden@example.com', blocked: true, medias: 1, album: $album);
        $visible = $this->createGuest('visible@example.com', medias: 1, album: $album);

        $this->client->request('GET', '/guests');
        self::assertResponseIsSuccessful();
        self::assertAnySelectorTextContains('.guest h4', $visible->getName());
        self::assertSelectorTextNotContains('.guests', $blocked->getName());

        $this->client->request('GET', '/guest/'.$blocked->getId());
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/portfolio/'.$album->getId());
        self::assertResponseIsSuccessful();
        self::assertAnySelectorTextSame('.media-title', $visible->getMedias()->first()->getTitle());
        self::assertSelectorTextNotContains('main', $blocked->getMedias()->first()->getTitle());
    }

    public function testInaDeletesAGuestWithTheirMediaAndFiles(): void
    {
        $guest = $this->createGuest('to-delete@example.com', medias: 2);
        $other = $this->createGuest('kept@example.com', medias: 1);
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');
        $mediaIds = $guest->getMedias()->map(static fn (Media $media): int => $media->getId())->toArray();
        $files = $guest->getMedias()->map(static fn (Media $media): string => "$projectDir/public/{$media->getPath()}")->toArray();
        $otherFile = "$projectDir/public/{$other->getMedias()->first()->getPath()}";
        $guestId = $guest->getId();
        $this->loginAsIna();

        $crawler = $this->client->request('GET', '/admin/guest');
        $this->client->submit(
            $crawler->filter('tr[data-guest="to-delete@example.com"]')->selectButton('Supprimer')->form()
        );

        self::assertResponseRedirects('/admin/guest');
        $this->entityManager()->clear();
        self::assertNull($this->userRepository()->find($guestId));
        foreach ($mediaIds as $id) {
            self::assertNull($this->mediaRepository()->find($id));
        }
        foreach ($files as $file) {
            self::assertFileDoesNotExist($file);
        }
        self::assertCount(1, $this->mediaRepository()->findBy(['user' => $other->getId()]));
        self::assertFileExists($otherFile);
    }

    public function testDeletingAUserInTheDatabaseDeletesTheirMedia(): void
    {
        $guest = $this->createGuest('sql-delete@example.com', medias: 1);
        $mediaId = $guest->getMedias()->first()->getId();

        $this->entityManager()->getConnection()->executeStatement('DELETE FROM "user" WHERE id = ?', [$guest->getId()]);

        self::assertFalse($this->entityManager()->getConnection()->fetchOne('SELECT 1 FROM media WHERE id = ?', [$mediaId]));
    }

    public function testInaCannotDeleteHerself(): void
    {
        $ina = $this->loginAsIna();

        $this->client->request('POST', "/admin/guest/{$ina->getId()}/delete");

        self::assertResponseStatusCodeSame(404);
        self::assertNotNull($this->userRepository()->find($ina->getId()));
    }

    public function testDeletingRequiresAValidCsrfToken(): void
    {
        $guest = $this->createGuest('csrf-delete@example.com');
        $this->loginAsIna();

        $this->client->request('POST', "/admin/guest/{$guest->getId()}/delete", ['_token' => 'invalid']);

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->userRepository()->find($guest->getId()));
    }

    public function testDeletingWithGetIsNotAllowed(): void
    {
        $guest = $this->createGuest('get-delete@example.com');
        $this->loginAsIna();

        $this->client->request('GET', "/admin/guest/{$guest->getId()}/delete");

        self::assertResponseStatusCodeSame(405);
        self::assertNotNull($this->userRepository()->find($guest->getId()));
    }

    #[DataProvider('provideGuestManagementRequests')]
    public function testGuestIsDeniedGuestManagement(string $method, string $url): void
    {
        $target = $this->createGuest('target@example.com');
        $this->client->loginUser($this->userRepository()->findOneBy(['email' => 'invite+1@example.com']));

        $this->client->request($method, sprintf($url, $target->getId()), ['access' => 'revoke', 'ids' => [$target->getId()]]);

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->userRepository()->find($target->getId()));
        self::assertFalse($this->reload($target)->isBlocked());
    }

    public static function provideGuestManagementRequests(): iterable
    {
        yield 'list' => ['GET', '/admin/guest'];
        yield 'add' => ['GET', '/admin/guest/add'];
        yield 'access' => ['POST', '/admin/guest/access'];
        yield 'delete' => ['POST', '/admin/guest/%d/delete'];
    }

    #[DataProvider('provideGuestManagementRequests')]
    public function testAnonymousIsRedirectedToLogin(string $method, string $url): void
    {
        $this->client->request($method, sprintf($url, 1));

        self::assertResponseRedirects('http://localhost/login');
    }

    private function createGuest(string $email, bool $blocked = false, int $medias = 0, ?Album $album = null): User
    {
        $entityManager = $this->entityManager();
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');
        $this->createdEmails[] = $email;

        $guest = new User();
        $guest->setName('Guest '.strstr($email, '@', true));
        $guest->setEmail($email);
        $guest->setBlocked($blocked);
        $guest->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($guest, 'password'));
        $entityManager->persist($guest);

        for ($i = 1; $i <= $medias; ++$i) {
            $path = sprintf('uploads/test-%s-%d.jpg', md5($email), $i);
            copy("$projectDir/fixtures/images/01.jpg", "$projectDir/public/$path");

            $media = new Media();
            $media->setUser($guest);
            $media->setAlbum($album);
            $media->setTitle("{$guest->getName()} photo $i");
            $media->setPath($path);
            $entityManager->persist($media);
            $guest->getMedias()->add($media);
        }
        $entityManager->flush();

        return $guest;
    }

    private function loginAsIna(): User
    {
        $ina = $this->userRepository()->findOneBy(['email' => 'ina@zaoui.com']);
        $this->client->loginUser($ina);

        return $ina;
    }

    private function assertLoginSucceeds(string $email, string $password): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/login');
        $this->client->submitForm('Connexion', ['_username' => $email, '_password' => $password]);

        $this->client->request('GET', '/admin/media');
        self::assertResponseIsSuccessful();
    }

    /**
     * Position of the guest's checkbox among the "ids[]" fields of the selection form.
     */
    private function checkboxIndex(Crawler $crawler, User $guest): int
    {
        $values = $crawler->filter('input[form="guest-selection"][name="ids[]"]')->each(
            static fn ($input): string => $input->attr('value')
        );

        return array_search((string) $guest->getId(), $values, true);
    }

    private function accessCsrfToken(): string
    {
        $crawler = $this->client->request('GET', '/admin/guest');

        return $crawler->filter('#guest-selection input[name="_token"]')->attr('value');
    }

    private function reload(User $user): User
    {
        $this->entityManager()->clear();

        return $this->userRepository()->find($user->getId());
    }

    private function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function userRepository(): UserRepository
    {
        return static::getContainer()->get(UserRepository::class);
    }

    private function mediaRepository(): MediaRepository
    {
        return static::getContainer()->get(MediaRepository::class);
    }
}
