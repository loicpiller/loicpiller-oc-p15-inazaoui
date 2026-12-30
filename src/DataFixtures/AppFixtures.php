<?php

namespace App\DataFixtures;

use App\Entity\Album;
use App\Entity\Media;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    private const ALBUMS = ['Paysages', 'Portraits', 'Urbain'];

    private const GUESTS = 4;

    private const MEDIAS_PER_GUEST = 2;

    private const PASSWORD = 'password';

    private int $mediaCount = 0;

    public function __construct(
        private Filesystem $filesystem,
        private UserPasswordHasherInterface $passwordHasher,
        private string $projectDir,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $ina = $this->createUser('Ina Zaoui', 'ina@zaoui.com', true);
        $manager->persist($ina);

        foreach (self::ALBUMS as $name) {
            $album = new Album();
            $album->setName($name);
            $manager->persist($album);

            for ($i = 1; $i <= 2; ++$i) {
                $manager->persist($this->createMedia($ina, "$name $i", $album));
            }
        }
        $manager->persist($this->createMedia($ina, 'Hors album'));

        for ($g = 1; $g <= self::GUESTS; ++$g) {
            $guest = $this->createUser("Invité $g", "invite+$g@example.com");
            $guest->setDescription("Photographe invité n°$g, présenté sur le portfolio d'Ina Zaoui.");
            $manager->persist($guest);

            for ($i = 1; $i <= self::MEDIAS_PER_GUEST; ++$i) {
                $manager->persist($this->createMedia($guest, "Invité $g - photo $i"));
            }
        }

        $manager->flush();
    }

    private function createUser(string $name, string $email, bool $admin = false): User
    {
        $user = new User();
        $user->setName($name);
        $user->setEmail($email);
        $user->setAdmin($admin);
        $user->setDescription(null);
        $user->setPassword($this->passwordHasher->hashPassword($user, self::PASSWORD));

        return $user;
    }

    /**
     * Each media gets its own file: deleting a media from the admin removes its file.
     */
    private function createMedia(User $user, string $title, ?Album $album = null): Media
    {
        $images = glob("$this->projectDir/fixtures/images/*.jpg");
        sort($images);
        $source = $images[$this->mediaCount % count($images)];
        $path = sprintf('uploads/fixture-%02d.jpg', ++$this->mediaCount);
        $this->filesystem->copy($source, "$this->projectDir/public/$path", true);

        $media = new Media();
        $media->setUser($user);
        $media->setAlbum($album);
        $media->setTitle($title);
        $media->setPath($path);

        return $media;
    }
}
