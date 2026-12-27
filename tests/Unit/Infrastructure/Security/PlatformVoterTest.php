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
use App\Infrastructure\Security\PlatformVoter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[CoversClass(PlatformVoter::class)]
final class PlatformVoterTest extends TestCase
{
    public function testASuperAdminManagesTheAssociationsAndTheirUsers(): void
    {
        $association = self::association('club-de-voile');

        self::assertGranted(PlatformVoter::MANAGE_ASSOCIATION, $association);
        self::assertGranted(PlatformVoter::ADD_MEMBER, $association);
        self::assertGranted(PlatformVoter::MANAGE_USER, self::admin($association));
        self::assertGranted(PlatformVoter::MANAGE_USER, User::superAdmin(new Email('grace@example.com')));
    }

    public function testADeactivatedAssociationOnlyRefusesNewMembers(): void
    {
        $association = self::association('club-de-voile');
        $association->deactivate();

        self::assertGranted(PlatformVoter::MANAGE_ASSOCIATION, $association);
        self::assertGranted(PlatformVoter::MANAGE_USER, self::admin($association));
        self::assertDenied(PlatformVoter::ADD_MEMBER, $association);
    }

    public function testNobodyChangesTheDemo(): void
    {
        $demo = self::association('ski-club-de-lanildut');

        self::assertDenied(PlatformVoter::MANAGE_ASSOCIATION, $demo);
        self::assertDenied(PlatformVoter::ADD_MEMBER, $demo);
        self::assertDenied(PlatformVoter::MANAGE_USER, self::admin($demo));
    }

    public function testASuperAdminImpersonatesTheUsersOfAnActiveAssociation(): void
    {
        $association = self::association('club-de-voile');
        $admin = self::admin($association);

        self::assertGranted(PlatformVoter::IMPERSONATE, $admin);
        self::assertGranted(PlatformVoter::IMPERSONATE, User::forAssociation($association, new Email('member@example.com')));
        self::assertDenied(PlatformVoter::IMPERSONATE, User::superAdmin(new Email('grace@example.com')));
        self::assertDenied(PlatformVoter::IMPERSONATE, self::admin(self::association('ski-club-de-lanildut')));
        self::assertDenied(PlatformVoter::IMPERSONATE, $admin, $admin);

        $association->deactivate();
        self::assertDenied(PlatformVoter::IMPERSONATE, $admin);
    }

    public function testAnAssociationAdminManagesNothingOnThePlatform(): void
    {
        $association = self::association('club-de-voile');
        $admin = self::admin($association);

        self::assertDenied(PlatformVoter::MANAGE_ASSOCIATION, $association, $admin);
        self::assertDenied(PlatformVoter::ADD_MEMBER, $association, $admin);
        self::assertDenied(PlatformVoter::MANAGE_USER, $admin, $admin);
    }

    private static function assertGranted(string $attribute, Association|User $subject): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, self::vote($attribute, $subject, User::superAdmin(new Email('ada@example.com'))));
    }

    private static function assertDenied(string $attribute, Association|User $subject, ?User $user = null): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote($attribute, $subject, $user ?? User::superAdmin(new Email('ada@example.com'))));
    }

    private static function vote(string $attribute, Association|User $subject, User $user): int
    {
        return new PlatformVoter(new DemoAssociation('ski-club-de-lanildut'))->vote(new UsernamePasswordToken($user, 'main', $user->getRoles()), $subject, [$attribute]);
    }

    private static function admin(Association $association): User
    {
        return User::forAssociation($association, new Email('lea@example.com'), role: Role::AssociationAdmin);
    }

    private static function association(string $slug): Association
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug($slug));

        return Association::register('Club', $slugGenerator);
    }
}
