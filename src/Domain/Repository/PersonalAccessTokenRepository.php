<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\PersonalAccessTokenException;
use App\Domain\Model\PersonalAccessToken;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\PersonalAccessTokenId;
use App\Domain\ValueObject\Id\UserId;

interface PersonalAccessTokenRepository
{
    /**
     * @throws PersonalAccessTokenException when the token does not exist or belongs to another association
     */
    public function get(AssociationId $associationId, PersonalAccessTokenId $id): PersonalAccessToken;

    /**
     * Searches every association: the bearer header of an MCP request carries the secret only, and the token gives the
     * association (ADR 0021).
     */
    public function findByHash(string $tokenHash): ?PersonalAccessToken;

    /**
     * @return list<PersonalAccessToken> the most recent first
     */
    public function listByUser(AssociationId $associationId, UserId $userId): array;

    /**
     * @return list<PersonalAccessToken> the most recent first
     */
    public function listByAssociation(AssociationId $associationId): array;

    public function save(PersonalAccessToken $token): void;

    /**
     * Writes the time of the last use in one query, without the audit log: a use is not a change of the token.
     */
    public function markUsed(PersonalAccessTokenId $id, \DateTimeImmutable $usedAt): void;
}
