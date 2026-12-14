<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\AccessToken;

use App\Application\AccessToken\RevokePersonalAccessToken;
use App\Domain\Exception\PersonalAccessTokenException;
use App\Domain\Model\Association;
use App\Domain\Model\PersonalAccessToken;
use App\Domain\Model\User;
use App\Domain\Repository\PersonalAccessTokenRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\PersonalAccessTokenId;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RevokePersonalAccessToken::class)]
final class RevokePersonalAccessTokenTest extends TestCase
{
    public function testItRevokesTheTokenOfTheAssociation(): void
    {
        $token = self::token();
        $associationId = $token->association->id;
        $repository = $this->createMock(PersonalAccessTokenRepository::class);
        $repository->expects($this->once())->method('get')->with($associationId, $token->id)->willReturn($token);
        $repository->expects($this->once())->method('save')->with($token);

        new RevokePersonalAccessToken($repository)($associationId, $token->id);

        self::assertTrue($token->isRevoked());
    }

    public function testATokenOfAnotherAssociationIsNotFound(): void
    {
        $token = self::token();
        $repository = self::createStub(PersonalAccessTokenRepository::class);
        $repository->method('get')->willThrowException(PersonalAccessTokenException::notFound($token->association->id, $token->id));

        $this->expectException(PersonalAccessTokenException::class);

        new RevokePersonalAccessToken($repository)($token->association->id, PersonalAccessTokenId::create());
    }

    private static function token(): PersonalAccessToken
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));
        $user = User::forAssociation(Association::register('Club de voile', $slugGenerator), new Email('jane@example.com'), 'Jane', 'Doe', 'hash');

        return PersonalAccessToken::issue($user, 'Chatbot', 'hash', null);
    }
}
