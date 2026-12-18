<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Demo\DemoAssociation;
use App\Infrastructure\Security\MemberVoter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[CoversClass(MemberVoter::class)]
final class MemberVoterTest extends TestCase
{
    public function testAnAdminOfTheAssociationManagesTheMembers(): void
    {
        $association = self::association('club-de-voile');

        self::assertSame(VoterInterface::ACCESS_GRANTED, self::vote(self::user($association, Role::AssociationAdmin), $association));
    }

    public function testAMemberDoesNotManageTheMembers(): void
    {
        $association = self::association('club-de-voile');

        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(self::user($association), $association));
    }

    public function testAnAdminOfAnotherAssociationDoesNotManageTheMembers(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(self::user(self::association('usc-sedan'), Role::AssociationAdmin), self::association('club-de-voile')));
    }

    public function testASuperAdminDoesNotManageTheMembers(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(User::superAdmin(new Email('admin@example.com')), self::association('club-de-voile')));
    }

    public function testTheDemoAdminDoesNotManageTheMembers(): void
    {
        $demo = self::association('ski-club-de-lanildut');

        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(self::user($demo, Role::AssociationAdmin), $demo));
    }

    private static function vote(User $user, Association $association): int
    {
        return new MemberVoter(new DemoAssociation('ski-club-de-lanildut'))->vote(new UsernamePasswordToken($user, 'main', $user->getRoles()), $association, [MemberVoter::MANAGE]);
    }

    private static function user(Association $association, Role $role = Role::User): User
    {
        return User::forAssociation($association, new Email('jane@example.com'), 'Jane', 'Doe', $role);
    }

    private static function association(string $slug): Association
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug($slug));

        return Association::register('Club', $slugGenerator);
    }
}
