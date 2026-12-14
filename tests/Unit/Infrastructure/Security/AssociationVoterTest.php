<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Security\AssociationVoter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[CoversClass(AssociationVoter::class)]
final class AssociationVoterTest extends TestCase
{
    private AssociationVoter $voter;
    private Association $association;

    protected function setUp(): void
    {
        $this->voter = new AssociationVoter();
        $this->association = $this->association('club-de-voile');
    }

    public function testItGrantsAccessToAMemberOfTheAssociation(): void
    {
        $member = User::forAssociation($this->association, new Email('member@example.com'), 'Jeanne', 'Martin', 'hash');

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($member));
    }

    public function testItDeniesAccessToAMemberOfAnotherAssociation(): void
    {
        $member = User::forAssociation($this->association('usc-sedan'), new Email('member@example.com'), 'Jeanne', 'Martin', 'hash');

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($member));
    }

    public function testItDeniesAccessToASuperAdmin(): void
    {
        $superAdmin = User::superAdmin(new Email('admin@example.com'), 'Super', 'Admin', 'hash');

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($superAdmin));
    }

    public function testItDeniesAccessToAnAnonymousVisitor(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->voter->vote(new NullToken(), $this->association, [AssociationVoter::MEMBER]),
        );
    }

    public function testItGrantsTheAdminPagesToAnAdminOfTheAssociation(): void
    {
        $admin = User::forAssociation($this->association, new Email('admin@example.com'), 'Jeanne', 'Martin', 'hash', Role::AssociationAdmin);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($admin, AssociationVoter::ADMIN));
    }

    public function testItDeniesTheAdminPagesToAMemberWhoIsNotAnAdmin(): void
    {
        $member = User::forAssociation($this->association, new Email('member@example.com'), 'Jeanne', 'Martin', 'hash');

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($member, AssociationVoter::ADMIN));
    }

    public function testItDeniesTheAdminPagesToAnAdminOfAnotherAssociation(): void
    {
        $admin = User::forAssociation($this->association('usc-sedan'), new Email('admin@example.com'), 'Jeanne', 'Martin', 'hash', Role::AssociationAdmin);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($admin, AssociationVoter::ADMIN));
    }

    public function testItAbstainsOnAnotherAttributeOrSubject(): void
    {
        $token = $this->token(User::superAdmin(new Email('admin@example.com'), 'Super', 'Admin', 'hash'));

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, $this->association, ['ROLE_USER']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new \stdClass(), [AssociationVoter::MEMBER]));
    }

    private function vote(User $user, string $attribute = AssociationVoter::MEMBER): int
    {
        return $this->voter->vote($this->token($user), $this->association, [$attribute]);
    }

    private function token(UserInterface $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    private function association(string $slug): Association
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug($slug));

        return Association::register($slug, $slugGenerator);
    }
}
