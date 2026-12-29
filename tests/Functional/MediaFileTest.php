<?php

namespace App\Tests\Functional;

use App\Repository\MediaRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class MediaFileTest extends WebTestCase
{
    public function testUploadedFileIsStoredInPublicUploads(): void
    {
        $client = $this->createClientLoggedAsIna();
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');

        // The browser moves the uploaded file: work on a copy.
        $upload = sys_get_temp_dir().'/upload-test.jpg';
        copy("$projectDir/fixtures/images/01.jpg", $upload);

        $client->request('GET', '/admin/media/add');
        $client->submitForm('Ajouter', [
            'media[title]' => 'Upload test',
            'media[file]' => $upload,
        ]);

        self::assertResponseRedirects('/admin/media');

        $media = static::getContainer()->get(MediaRepository::class)->findOneBy(['title' => 'Upload test']);
        self::assertNotNull($media);
        self::assertFileExists("$projectDir/public/{$media->getPath()}");

        unlink("$projectDir/public/{$media->getPath()}");
    }

    public function testUploadRejectsFileThatIsNotAnImage(): void
    {
        $client = $this->createClientLoggedAsIna();

        // The content decides, not the extension.
        $upload = sys_get_temp_dir().'/not-an-image.jpg';
        file_put_contents($upload, 'This is a text file.');

        $this->assertUploadIsRejected($client, $upload, 'Le fichier doit être une image (JPEG, PNG ou WebP).');
    }

    public function testUploadRejectsImageLargerThan2Megabytes(): void
    {
        $client = $this->createClientLoggedAsIna();
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');

        // A valid JPEG file, padded to 1 byte over 2 MB.
        $upload = sys_get_temp_dir().'/too-large.jpg';
        copy("$projectDir/fixtures/images/01.jpg", $upload);
        file_put_contents($upload, str_repeat("\0", 2_000_001 - filesize($upload)), FILE_APPEND);

        $this->assertUploadIsRejected($client, $upload, 'Le fichier ne doit pas dépasser 2 Mo.');
    }

    public function testUploadAcceptsImageOf2Megabytes(): void
    {
        $client = $this->createClientLoggedAsIna();
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');

        $upload = sys_get_temp_dir().'/max-size.jpg';
        copy("$projectDir/fixtures/images/01.jpg", $upload);
        file_put_contents($upload, str_repeat("\0", 2_000_000 - filesize($upload)), FILE_APPEND);

        $client->request('GET', '/admin/media/add');
        $client->submitForm('Ajouter', [
            'media[title]' => 'Max size',
            'media[file]' => $upload,
        ]);

        self::assertResponseRedirects('/admin/media');

        $media = static::getContainer()->get(MediaRepository::class)->findOneBy(['title' => 'Max size']);
        self::assertNotNull($media);
        unlink("$projectDir/public/{$media->getPath()}");
    }

    public function testDeletingMediaRemovesItsFile(): void
    {
        $client = $this->createClientLoggedAsIna();
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');
        $media = static::getContainer()->get(MediaRepository::class)->findOneBy([], ['id' => 'ASC']);
        $id = $media->getId();
        $file = "$projectDir/public/{$media->getPath()}";
        self::assertFileExists($file);

        $crawler = $client->request('GET', '/admin/media');
        $client->submit($crawler->filter("form[action=\"/admin/media/delete/$id\"]")->form());

        self::assertResponseRedirects('/admin/media');
        self::assertNull(static::getContainer()->get(MediaRepository::class)->find($id));
        self::assertFileDoesNotExist($file);
    }

    private function assertUploadIsRejected(KernelBrowser $client, string $upload, string $error): void
    {
        $title = 'Rejected '.basename($upload);
        $client->request('GET', '/admin/media/add');
        $client->submitForm('Ajouter', [
            'media[title]' => $title,
            'media[file]' => $upload,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', $error);
        self::assertNull(static::getContainer()->get(MediaRepository::class)->findOneBy(['title' => $title]));
    }

    private function createClientLoggedAsIna(): KernelBrowser
    {
        $client = static::createClient();
        $ina = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'ina@zaoui.com']);

        return $client->loginUser($ina);
    }
}
