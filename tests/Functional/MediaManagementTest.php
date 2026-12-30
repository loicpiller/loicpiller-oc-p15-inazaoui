<?php

namespace App\Tests\Functional;

use App\Entity\Media;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class MediaManagementTest extends WebTestCase
{
    private KernelBrowser $client;
    private Connection $connection;
    private User $ina;

    /**
     * @var string[]
     */
    private array $files = [];

    /**
     * The rollback in tearDown() restores the fixtures. The kernel must not reboot between
     * two requests, because a reboot opens another connection.
     */
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->ina = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'ina@zaoui.com']);
        $this->client->loginUser($this->ina);
        $this->connection = static::getContainer()->get(Connection::class);
        $this->connection->beginTransaction();
        $this->connection->executeStatement('DELETE FROM media');
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function testMediaWithoutUserIsListed(): void
    {
        $this->createMedias(1, null);

        $this->client->request('GET', '/admin/media');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'tbody tr');
    }

    /**
     * A page holds 25 media.
     */
    public function testListLinksToTheSecondPageFrom26Medias(): void
    {
        $this->createMedias(26, $this->ina);

        $this->client->request('GET', '/admin/media');

        self::assertSelectorCount(25, 'tbody tr');

        $this->client->clickLink('2');
        self::assertSelectorCount(1, 'tbody tr');
        self::assertSelectorTextSame('.pagination .active', '2');
    }

    #[DataProvider('provideOutOfRangePages')]
    public function testOutOfRangePageShowsTheNearestPage(int $page, string $expected): void
    {
        $this->createMedias(26, $this->ina);

        $this->client->request('GET', "/admin/media?page=$page");

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.pagination .active', $expected);
    }

    public static function provideOutOfRangePages(): iterable
    {
        yield 'negative' => [-1, '1'];
        yield 'zero' => [0, '1'];
        yield 'after the last page' => [99, '2'];
    }

    public function testEmptyListHasOnePage(): void
    {
        $this->client->request('GET', '/admin/media');

        self::assertSelectorCount(1, '.pagination .page-item');
        self::assertSelectorTextSame('.pagination .active', '1');
    }

    public function testMediaWithoutFileIsRejected(): void
    {
        $this->client->request('GET', '/admin/media/add');
        $this->client->submitForm('Ajouter', ['media[title]' => 'No file']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'L\'image est obligatoire.');
    }

    public function testMediaWithoutTitleIsRejected(): void
    {
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');
        $upload = sys_get_temp_dir().'/no-title.jpg';
        copy("$projectDir/fixtures/images/01.jpg", $upload);
        $uploads = glob("$projectDir/public/uploads/*");

        $this->client->request('GET', '/admin/media/add');
        $this->client->submitForm('Ajouter', ['media[title]' => '', 'media[file]' => $upload]);
        $this->files = [$upload, ...array_diff(glob("$projectDir/public/uploads/*"), $uploads)];

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Le titre est obligatoire.');
        self::assertSame([$upload], $this->files);
    }

    public function testUnknownMediaIsNotFound(): void
    {
        $this->client->request('POST', '/admin/media/delete/999999');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * A link on another site must not be able to delete a media.
     */
    public function testDeletingWithGetIsNotAllowed(): void
    {
        [$media] = $this->createMedias(1, $this->ina);

        $this->client->request('GET', '/admin/media/delete/'.$media->getId());

        self::assertResponseStatusCodeSame(405);
    }

    public function testDeletingRequiresAValidCsrfToken(): void
    {
        [$media] = $this->createMedias(1, $this->ina);

        $this->client->request('POST', '/admin/media/delete/'.$media->getId(), ['_token' => 'invalid']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->connection->fetchOne('SELECT COUNT(*) FROM media'));
    }

    /**
     * @return Media[]
     */
    private function createMedias(int $count, ?User $user): array
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');
        $medias = [];

        for ($i = 1; $i <= $count; ++$i) {
            $path = "uploads/test-media-$i.jpg";
            $this->files[] = "$projectDir/public/$path";
            copy("$projectDir/fixtures/images/01.jpg", "$projectDir/public/$path");

            $media = new Media();
            $media->setUser($user);
            $media->setTitle("Media $i");
            $media->setPath($path);
            $entityManager->persist($media);
            $medias[] = $media;
        }
        $entityManager->flush();

        return $medias;
    }
}
