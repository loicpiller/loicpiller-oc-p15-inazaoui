<?php

namespace App\Tests\Functional;

use App\Repository\MediaRepository;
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

    public function testDeletingMediaRemovesItsFile(): void
    {
        $client = $this->createClientLoggedAsIna();
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');
        $media = static::getContainer()->get(MediaRepository::class)->findOneBy([], ['id' => 'ASC']);
        $id = $media->getId();
        $file = "$projectDir/public/{$media->getPath()}";
        self::assertFileExists($file);

        $client->request('GET', "/admin/media/delete/$id");

        self::assertResponseRedirects('/admin/media');
        self::assertNull(static::getContainer()->get(MediaRepository::class)->find($id));
        self::assertFileDoesNotExist($file);
    }

    private function createClientLoggedAsIna(): KernelBrowser
    {
        $client = static::createClient();
        $ina = static::getContainer()->get('security.user.provider.concrete.app_user_provider')->loadUserByIdentifier('ina');

        return $client->loginUser($ina);
    }
}
