<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\ValueObject\Id\AssociationId;

/**
 * The filters of the users of the platform. A null filter keeps every user.
 */
final readonly class UserSearch
{
    /**
     * @param string|null $query a text to find in the name or the email, without regard to case
     */
    public function __construct(
        public ?string $query = null,
        public ?AssociationId $associationId = null,
    ) {
    }
}
