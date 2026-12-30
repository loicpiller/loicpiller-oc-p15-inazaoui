<?php

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

class UserTest extends TestCase
{
    public function testNewUserIsAnActiveGuestWithoutMedia(): void
    {
        $user = new User();

        self::assertFalse($user->isAdmin());
        self::assertFalse($user->isBlocked());
        self::assertCount(0, $user->getMedias());
        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testAdminHasTheAdminRole(): void
    {
        $user = new User();
        $user->setAdmin(true);

        self::assertSame(['ROLE_ADMIN'], $user->getRoles());
    }

    public function testUserIsIdentifiedByEmail(): void
    {
        $user = new User();
        self::assertSame('', $user->getUserIdentifier());

        $user->setEmail('guest@example.com');
        self::assertSame('guest@example.com', $user->getUserIdentifier());
    }

    public function testSerializedUserDoesNotContainThePasswordHash(): void
    {
        $user = new User();
        $user->setEmail('guest@example.com');
        $user->setPassword('password-hash');

        $serialized = serialize($user);

        self::assertStringNotContainsString('password-hash', $serialized);
        $restored = unserialize($serialized);
        self::assertSame('guest@example.com', $restored->getEmail());
        self::assertSame(hash('crc32c', 'password-hash'), $restored->getPassword());
    }

    public function testSerializedUserWithoutPasswordKeepsANullPassword(): void
    {
        self::assertNull(unserialize(serialize(new User()))->getPassword());
    }
}
