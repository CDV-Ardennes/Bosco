<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\PersonalAccessTokenId;
use App\Domain\ValueObject\Id\UserId;

final class PersonalAccessTokenException extends \DomainException implements Exception
{
    public static function notFound(AssociationId $associationId, PersonalAccessTokenId $id): self
    {
        return new self(\sprintf('Personal access token "%s" not found in association "%s".', $id, $associationId));
    }

    public static function userWithoutAssociation(UserId $userId): self
    {
        return new self(\sprintf('The user "%s" is not a member of an association, so they cannot get a personal access token.', $userId));
    }

    public static function emptyLabel(): self
    {
        return new self('The label of a personal access token cannot be empty.');
    }

    public static function labelTooLong(int $maxLength): self
    {
        return new self(\sprintf('The label of a personal access token cannot be longer than %d characters.', $maxLength));
    }

    public static function expiryInThePast(): self
    {
        return new self('A personal access token cannot expire in the past.');
    }

    public static function alreadyRevoked(PersonalAccessTokenId $id): self
    {
        return new self(\sprintf('The personal access token "%s" is already revoked.', $id));
    }
}
