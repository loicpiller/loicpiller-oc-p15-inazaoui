<?php

namespace App\Tests\Unit\Security;

use App\Entity\Media;
use App\Entity\User;
use App\Security\Voter\MediaVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\Voter\RoleVoter;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class MediaVoterTest extends TestCase
{
    private MediaVoter $voter;

    protected function setUp(): void
    {
        $this->voter = new MediaVoter(new AccessDecisionManager([new RoleVoter()]));
    }

    public function testGuestManagesTheirOwnMedia(): void
    {
        $guest = $this->createUser(1);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($guest, $this->createMedia($guest)));
    }

    public function testGuestCannotManageTheMediaOfAnotherUser(): void
    {
        $vote = new Vote();

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote($this->createUser(1), $this->createMedia($this->createUser(2)), $vote),
        );
        self::assertSame(['The media belongs to another user.'], $vote->reasons);
    }

    public function testGuestCannotManageAMediaWithoutUser(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->createUser(1), $this->createMedia(null)));
    }

    public function testAdminManagesTheMediaOfAnotherUser(): void
    {
        $admin = $this->createUser(1);
        $admin->setAdmin(true);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($admin, $this->createMedia($this->createUser(2))));
    }

    public function testAnonymousCannotManageAMedia(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->voter->vote(new NullToken(), $this->createMedia($this->createUser(1)), [MediaVoter::MANAGE]),
        );
    }

    public function testVoterAbstainsOnOtherAttributesAndSubjects(): void
    {
        $user = $this->createUser(1);
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, $this->createMedia($user), ['OTHER']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, $user, [MediaVoter::MANAGE]));
    }

    private function vote(User $user, Media $media, ?Vote $vote = null): int
    {
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());

        return $this->voter->vote($token, $media, [MediaVoter::MANAGE], $vote);
    }

    /**
     * The voter compares the IDs, which only the database sets.
     */
    private function createUser(int $id): User
    {
        $user = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, $id);

        return $user;
    }

    private function createMedia(?User $user): Media
    {
        $media = new Media();
        $media->setUser($user);

        return $media;
    }
}
