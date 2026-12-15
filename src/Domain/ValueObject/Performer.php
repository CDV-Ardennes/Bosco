<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\User;

/**
 * Who did a maintenance: a member of the association, or a name typed as free text, such as a garage. Never both.
 */
final readonly class Performer
{
    public const int NAME_MAX_LENGTH = 100;

    private function __construct(
        public ?User $member,
        public ?string $name,
    ) {
    }

    public static function member(User $member): self
    {
        return new self($member, null);
    }

    /**
     * @throws MaintenanceException when the name is empty or too long
     */
    public static function named(string $name): self
    {
        $name = trim($name);
        if ('' === $name) {
            throw MaintenanceException::emptyText('performer name');
        }
        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw MaintenanceException::textTooLong('performer name', self::NAME_MAX_LENGTH);
        }

        return new self(null, $name);
    }
}
