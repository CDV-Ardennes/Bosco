<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Domain\Model\Association;
use App\Domain\Model\PersonalAccessToken;
use App\Domain\Model\User;
use App\Domain\Repository\PersonalAccessTokenRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Security\PersonalAccessTokenHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

#[CoversClass(PersonalAccessTokenHandler::class)]
final class PersonalAccessTokenHandlerTest extends TestCase
{
    private const string NOW = '2026-12-14 10:00:00';

    public function testItAuthenticatesTheOwnerOfAnActiveTokenAndMarksItUsed(): void
    {
        $token = self::token();
        $repository = $this->createMock(PersonalAccessTokenRepository::class);
        $repository->expects($this->once())->method('findByHash')->with(PersonalAccessToken::hash('secret'))->willReturn($token);
        $repository->expects($this->once())->method('markUsed')->with($token->id, new \DateTimeImmutable(self::NOW));

        $badge = new PersonalAccessTokenHandler($repository, new MockClock(new \DateTimeImmutable(self::NOW)))->getUserBadgeFrom('secret');

        self::assertSame('jane@example.com', $badge->getUserIdentifier());
        self::assertSame($token->user, $badge->getUser());
    }

    public function testAnUnknownTokenIsRefused(): void
    {
        $repository = $this->createMock(PersonalAccessTokenRepository::class);
        $repository->method('findByHash')->willReturn(null);
        $repository->expects($this->never())->method('markUsed');

        $this->expectException(BadCredentialsException::class);

        new PersonalAccessTokenHandler($repository, new MockClock(new \DateTimeImmutable(self::NOW)))->getUserBadgeFrom('secret');
    }

    public function testARevokedTokenIsRefused(): void
    {
        $token = self::token();
        $token->revoke();
        $repository = self::createStub(PersonalAccessTokenRepository::class);
        $repository->method('findByHash')->willReturn($token);

        $this->expectException(BadCredentialsException::class);

        new PersonalAccessTokenHandler($repository, new MockClock(new \DateTimeImmutable(self::NOW)))->getUserBadgeFrom('secret');
    }

    public function testAnExpiredTokenIsRefused(): void
    {
        $token = self::token(new \DateTimeImmutable('+1 day'));
        $repository = self::createStub(PersonalAccessTokenRepository::class);
        $repository->method('findByHash')->willReturn($token);

        $this->expectException(BadCredentialsException::class);

        new PersonalAccessTokenHandler($repository, new MockClock('+2 days'))->getUserBadgeFrom('secret');
    }

    private static function token(?\DateTimeImmutable $expiresAt = null): PersonalAccessToken
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));
        $user = User::forAssociation(Association::register('Club de voile', $slugGenerator), new Email('jane@example.com'), 'Jane', 'Doe', 'hash');

        return PersonalAccessToken::issue($user, 'Chatbot', PersonalAccessToken::hash('secret'), $expiresAt);
    }
}
