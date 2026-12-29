<?php

namespace App\Tests\Unit\Security;

use App\Entity\User;
use App\Security\UserChecker;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

class UserCheckerTest extends TestCase
{
    #[DoesNotPerformAssertions]
    public function testActiveUserIsAccepted(): void
    {
        (new UserChecker())->checkPostAuth(new User());
    }

    public function testBlockedUserIsRejected(): void
    {
        $user = new User();
        $user->setBlocked(true);

        $this->expectException(CustomUserMessageAccountStatusException::class);
        $this->expectExceptionMessage('Votre accès a été révoqué.');

        (new UserChecker())->checkPostAuth($user);
    }

    /**
     * The status must not be shown before the password is checked.
     */
    #[DoesNotPerformAssertions]
    public function testBlockedUserIsNotRejectedBeforeThePasswordCheck(): void
    {
        $user = new User();
        $user->setBlocked(true);

        (new UserChecker())->checkPreAuth($user);
    }
}
