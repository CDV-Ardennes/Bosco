<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\PersonalAccessTokenException;
use App\Domain\Model\Association;
use App\Domain\Model\PersonalAccessToken;
use App\Domain\Model\User;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(PersonalAccessToken::class)]
final class PersonalAccessTokenTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testItIsIssuedToAMemberInTheirAssociation(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $user = self::member();

        $token = PersonalAccessToken::issue($user, '  Chatbot  ', PersonalAccessToken::hash('secret'), new \DateTimeImmutable('2027-03-14 10:00:00'));

        self::assertSame($user, $token->user);
        self::assertSame($user->association, $token->association);
        self::assertSame('Chatbot', $token->label);
        self::assertSame(hash('sha256', 'secret'), $token->tokenHash);
        self::assertEquals(new \DateTimeImmutable('2026-12-14 10:00:00'), $token->createdAt);
        self::assertNull($token->lastUsedAt);
        self::assertTrue($token->isActive(new \DateTimeImmutable('2026-12-14 10:00:00')));
    }

    public function testASuperAdminCannotGetAToken(): void
    {
        $this->expectException(PersonalAccessTokenException::class);

        PersonalAccessToken::issue(User::superAdmin(new Email('admin@example.com'), 'Super', 'Admin', 'hash'), 'Chatbot', 'hash', null);
    }

    public function testTheLabelCannotBeEmpty(): void
    {
        $this->expectException(PersonalAccessTokenException::class);

        PersonalAccessToken::issue(self::member(), '  ', 'hash', null);
    }

    public function testTheLabelHasAMaximumLength(): void
    {
        $this->expectException(PersonalAccessTokenException::class);

        PersonalAccessToken::issue(self::member(), str_repeat('a', PersonalAccessToken::LABEL_MAX_LENGTH + 1), 'hash', null);
    }

    public function testItCannotExpireInThePast(): void
    {
        self::mockTime('2026-12-14 10:00:00');

        $this->expectException(PersonalAccessTokenException::class);

        PersonalAccessToken::issue(self::member(), 'Chatbot', 'hash', new \DateTimeImmutable('2026-12-14 09:00:00'));
    }

    public function testItExpiresAtItsExpiryDate(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $token = PersonalAccessToken::issue(self::member(), 'Chatbot', 'hash', new \DateTimeImmutable('2026-12-15 10:00:00'));

        self::assertTrue($token->isActive(new \DateTimeImmutable('2026-12-15 09:59:59')));
        self::assertTrue($token->isExpired(new \DateTimeImmutable('2026-12-15 10:00:00')));
        self::assertFalse($token->isActive(new \DateTimeImmutable('2026-12-15 10:00:00')));
    }

    public function testATokenWithoutExpiryNeverExpires(): void
    {
        $token = PersonalAccessToken::issue(self::member(), 'Chatbot', 'hash', null);

        self::assertFalse($token->isExpired(new \DateTimeImmutable('2100-01-01')));
    }

    public function testARevokedTokenIsNotActive(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $token = PersonalAccessToken::issue(self::member(), 'Chatbot', 'hash', null);
        self::mockTime('2026-12-14 11:00:00');

        $token->revoke();

        self::assertTrue($token->isRevoked());
        self::assertFalse($token->isActive(new \DateTimeImmutable('2026-12-14 11:00:00')));
        self::assertEquals(new \DateTimeImmutable('2026-12-14 11:00:00'), $token->revokedAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-14 11:00:00'), $token->updatedAt);
    }

    public function testATokenIsRevokedOnce(): void
    {
        $token = PersonalAccessToken::issue(self::member(), 'Chatbot', 'hash', null);
        $token->revoke();

        $this->expectException(PersonalAccessTokenException::class);

        $token->revoke();
    }

    private static function member(): User
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));

        return User::forAssociation(Association::register('Club de voile', $slugGenerator), new Email('jane@example.com'), 'Jane', 'Doe', 'hash');
    }
}
