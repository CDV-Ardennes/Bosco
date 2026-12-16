<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Domain\Model\Association;
use App\Domain\Model\PersonalAccessToken;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Demo\DemoAssociation;
use App\Infrastructure\Security\PersonalAccessTokenVoter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[CoversClass(PersonalAccessTokenVoter::class)]
final class PersonalAccessTokenVoterTest extends TestCase
{
    private Association $association;
    private PersonalAccessToken $token;

    protected function setUp(): void
    {
        $this->association = self::association('club-de-voile');
        $this->token = PersonalAccessToken::issue(self::user($this->association, 'owner@example.com'), 'Chatbot', 'hash', null);
    }

    public function testTheOwnerCanRevokeTheirToken(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->token->user));
    }

    public function testAnAdminOfTheAssociationCanRevokeTheToken(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(self::user($this->association, 'admin@example.com', Role::AssociationAdmin)));
    }

    public function testAnotherMemberCannotRevokeTheToken(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(self::user($this->association, 'member@example.com')));
    }

    public function testAnAdminOfAnotherAssociationCannotRevokeTheToken(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(self::user(self::association('usc-sedan'), 'admin@example.com', Role::AssociationAdmin)));
    }

    private function vote(User $user): int
    {
        return new PersonalAccessTokenVoter(new DemoAssociation(''))->vote(new UsernamePasswordToken($user, 'main', $user->getRoles()), $this->token, [PersonalAccessTokenVoter::REVOKE]);
    }

    private static function user(Association $association, string $email, Role $role = Role::User): User
    {
        return User::forAssociation($association, new Email($email), 'Jane', 'Doe', 'hash', $role);
    }

    private static function association(string $slug): Association
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug($slug));

        return Association::register($slug, $slugGenerator);
    }
}
