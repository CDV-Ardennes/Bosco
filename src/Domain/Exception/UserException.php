<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\UserId;

final class UserException extends \DomainException implements Exception
{
    public static function notFound(AssociationId $associationId, UserId $id): self
    {
        return new self(\sprintf('User "%s" not found in association "%s".', $id, $associationId));
    }

    public static function notFoundOnPlatform(UserId $id): self
    {
        return new self(\sprintf('User "%s" not found.', $id));
    }

    public static function cannotChangeOwnRole(): self
    {
        return new self('A user cannot change their own role.');
    }

    public static function cannotRemoveSelf(): self
    {
        return new self('A user cannot remove themself.');
    }

    public static function lastAdmin(): self
    {
        return new self('The last admin of an association cannot be demoted or removed.');
    }

    public static function superAdminCannotBelongToAssociation(): self
    {
        return new self('A super admin cannot belong to an association.');
    }

    public static function notAnAssociationMember(UserId $id): self
    {
        return new self(\sprintf('User "%s" is not a member of an association.', $id));
    }
}
