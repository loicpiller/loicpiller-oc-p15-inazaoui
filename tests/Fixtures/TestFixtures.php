<?php

namespace App\Tests\Fixtures;

use App\Entity\Album;
use App\Entity\Media;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Data set of the automated tests. The files are named test-fixture-*.jpg: the tests
 * delete media, and must not delete the files of the development fixtures.
 *
 * The media of Ina and of "Invité 3" are the reference data of FrontTest: no other test
 * may change them. The guests are created first because MediaFileTest deletes the first media.
 */
class TestFixtures extends Fixture implements FixtureGroupInterface
{
    private int $mediaCount = 0;

    public function __construct(
        private Filesystem $filesystem,
        private UserPasswordHasherInterface $passwordHasher,
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
    ) {
    }

    public static function getGroups(): array
    {
        return ['test'];
    }

    public function load(ObjectManager $manager): void
    {
        $albums = [];
        foreach (['Paysages', 'Portraits', 'Album vide'] as $name) {
            $albums[$name] = new Album();
            $albums[$name]->setName($name);
            $manager->persist($albums[$name]);
        }

        for ($i = 1; $i <= 4; ++$i) {
            $guest = $this->createUser($manager, "Invité $i", "invite+$i@example.com", "Description de l'invité $i.");
            $this->createMedia($manager, $guest, "Invité $i - photo 1");
            $this->createMedia($manager, $guest, "Invité $i - photo 2", 3 === $i ? $albums['Portraits'] : null);
        }

        $this->createUser($manager, 'Invité sans média', 'sans-media@example.com');

        $blocked = $this->createUser($manager, 'Invité bloqué', 'bloque@example.com');
        $blocked->setBlocked(true);
        $this->createMedia($manager, $blocked, 'Invité bloqué - photo 1', $albums['Portraits']);

        $ina = $this->createUser($manager, 'Ina Zaoui', 'ina@zaoui.com');
        $ina->setAdmin(true);
        $this->createMedia($manager, $ina, 'Paysages 1', $albums['Paysages']);
        $this->createMedia($manager, $ina, 'Paysages 2', $albums['Paysages']);
        $this->createMedia($manager, $ina, 'Portraits 1', $albums['Portraits']);
        $this->createMedia($manager, $ina, 'Hors album');

        $manager->flush();
    }

    private function createUser(ObjectManager $manager, string $name, string $email, ?string $description = null): User
    {
        $user = new User();
        $user->setName($name);
        $user->setEmail($email);
        $user->setDescription($description);
        $user->setPassword($this->passwordHasher->hashPassword($user, 'password'));
        $manager->persist($user);

        return $user;
    }

    private function createMedia(ObjectManager $manager, User $user, string $title, ?Album $album = null): void
    {
        $path = sprintf('uploads/test-fixture-%02d.jpg', ++$this->mediaCount);
        $this->filesystem->copy("$this->projectDir/fixtures/images/01.jpg", "$this->projectDir/public/$path", true);

        $media = new Media();
        $media->setUser($user);
        $media->setAlbum($album);
        $media->setTitle($title);
        $media->setPath($path);
        $manager->persist($media);
    }
}
