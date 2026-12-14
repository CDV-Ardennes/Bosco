<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Security\ChatToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ChatToken::class)]
final class ChatTokenTest extends TestCase
{
    public function testATokenCarriesTheUserAndTheAssociation(): void
    {
        $user = self::member();
        $chatToken = new ChatToken('secret', new MockClock('2026-12-14 10:00:00'));

        $token = $chatToken->issue($user);

        self::assertStringStartsWith('bosco_chat_', $token);
        self::assertTrue(ChatToken::supports($token));
        self::assertFalse(ChatToken::supports('bosco_pat_abc'));
        $claims = $chatToken->verify($token);
        self::assertNotNull($claims);
        self::assertSame([(string) $user->id, (string) $user->association?->id], [(string) $claims[0], (string) $claims[1]]);
    }

    public function testATokenExpiresAfterAFewMinutes(): void
    {
        $clock = new MockClock('2026-12-14 10:00:00');
        $chatToken = new ChatToken('secret', $clock);
        $token = $chatToken->issue(self::member());

        $clock->sleep(ChatToken::LIFETIME - 1);
        self::assertNotNull($chatToken->verify($token));

        $clock->sleep(1);
        self::assertNull($chatToken->verify($token));
    }

    public function testAForgedTokenIsRefused(): void
    {
        $clock = new MockClock('2026-12-14 10:00:00');
        $token = new ChatToken('another secret', $clock)->issue(self::member());
        $chatToken = new ChatToken('secret', $clock);

        self::assertNull($chatToken->verify($token));
        [$payload] = explode('.', substr($chatToken->issue(self::member()), \strlen(ChatToken::PREFIX)));
        self::assertNull($chatToken->verify(ChatToken::PREFIX.$payload.'.'.explode('.', $token)[1]));
        self::assertNull($chatToken->verify(ChatToken::PREFIX.'garbage'));
        self::assertNull($chatToken->verify('bosco_pat_abc'));
    }

    public function testASuperAdminGetsNoToken(): void
    {
        $this->expectException(\LogicException::class);

        new ChatToken('secret', new MockClock())->issue(User::superAdmin(new Email('admin@example.com'), 'Super', 'Admin', 'hash'));
    }

    public function testAnEmptySecretSignsNothing(): void
    {
        $this->expectException(\LogicException::class);

        new ChatToken('', new MockClock())->issue(self::member());
    }

    private static function member(): User
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));

        return User::forAssociation(Association::register('Club de voile', $slugGenerator), new Email('jane@example.com'), 'Jane', 'Doe', 'hash');
    }
}
