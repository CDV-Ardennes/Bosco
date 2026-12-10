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

    public static function emptyName(): self
    {
        return new self('The first name and the last name of a user cannot be empty.');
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
