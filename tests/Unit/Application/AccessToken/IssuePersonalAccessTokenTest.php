<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\AccessToken;

use App\Application\AccessToken\IssuePersonalAccessToken;
use App\Domain\Model\Association;
use App\Domain\Model\PersonalAccessToken;
use App\Domain\Model\User;
use App\Domain\Repository\PersonalAccessTokenRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(IssuePersonalAccessToken::class)]
final class IssuePersonalAccessTokenTest extends TestCase
{
    public function testItSavesTheHashAndReturnsTheSecretOnce(): void
    {
        $user = self::member();
        $repository = $this->createMock(PersonalAccessTokenRepository::class);
        $repository->expects($this->once())->method('save')->with(self::isInstanceOf(PersonalAccessToken::class));

        $issued = new IssuePersonalAccessToken($repository)($user, 'Chatbot', new \DateTimeImmutable('+90 days'));

        self::assertStringStartsWith(IssuePersonalAccessToken::PREFIX, $issued->secret);
        self::assertMatchesRegularExpression('/^bosco_pat_[A-Za-z0-9_-]{43}$/', $issued->secret);
        self::assertSame(PersonalAccessToken::hash($issued->secret), $issued->token->tokenHash);
        self::assertSame($user, $issued->token->user);
    }

    public function testEachTokenHasItsOwnSecret(): void
    {
        $issue = new IssuePersonalAccessToken(self::createStub(PersonalAccessTokenRepository::class));

        self::assertNotSame($issue(self::member(), 'A', null)->secret, $issue(self::member(), 'B', null)->secret);
    }

    private static function member(): User
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));

        return User::forAssociation(Association::register('Club de voile', $slugGenerator), new Email('jane@example.com'), 'Jane', 'Doe', 'hash');
    }
}
