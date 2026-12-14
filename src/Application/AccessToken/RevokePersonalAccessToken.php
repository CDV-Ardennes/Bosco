<?php
declare(strict_types=1);

namespace App\Application\AccessToken;

use App\Domain\Model\PersonalAccessToken;
use App\Domain\Repository\PersonalAccessTokenRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\PersonalAccessTokenId;

final readonly class RevokePersonalAccessToken
{
    public function __construct(private PersonalAccessTokenRepository $personalAccessTokenRepository)
    {
    }

    public function __invoke(AssociationId $associationId, PersonalAccessTokenId $id): PersonalAccessToken
    {
        $token = $this->personalAccessTokenRepository->get($associationId, $id);
        $token->revoke();
        $this->personalAccessTokenRepository->save($token);

        return $token;
    }
}
