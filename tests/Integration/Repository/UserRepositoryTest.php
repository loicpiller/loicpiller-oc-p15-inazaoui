<?php

namespace App\Tests\Integration\Repository;

use App\Repository\UserRepository;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class UserRepositoryTest extends KernelTestCase
{
    public function testUpgradePasswordStoresTheNewHash(): void
    {
        $connection = static::getContainer()->get(Connection::class);
        $repository = static::getContainer()->get(UserRepository::class);
        $connection->beginTransaction();

        try {
            $repository->upgradePassword($repository->findOneBy(['email' => 'invite+1@example.com']), 'new-hash');

            self::assertSame(
                'new-hash',
                $connection->fetchOne('SELECT password FROM "user" WHERE email = ?', ['invite+1@example.com']),
            );
        } finally {
            $connection->rollBack();
        }
    }
}
