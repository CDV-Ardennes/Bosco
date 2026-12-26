<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\StorageLocationException;
use App\Domain\ValueObject\Id\StorageLocationId;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Clock\Clock;

/**
 * A place where an association stores its equipment, such as « Hangar » (ADR 0012).
 *
 * The name is unique in the association, without regard to case. The form validation checks this rule,
 * the domain and the database don't (ADR 0009).
 */
#[Entity]
#[Table(name: 'storage_location')]
class StorageLocation
{
    use Timestamps;

    public const int NAME_MAX_LENGTH = 255;

    #[Id]
    #[Column(type: 'storage_location_id')]
    public private(set) StorageLocationId $id;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Association $association;

    #[Column(length: self::NAME_MAX_LENGTH)]
    public private(set) string $name;

    public function __construct(Association $association, string $name)
    {
        $this->id = StorageLocationId::create();
        $this->association = $association;
        $this->name = self::validName($name);
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    public function rename(string $name): void
    {
        $this->name = self::validName($name);
        $this->touch();
    }

    private static function validName(string $name): string
    {
        $name = trim($name);
        if ('' === $name) {
            throw StorageLocationException::emptyName();
        }
        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw StorageLocationException::nameTooLong(self::NAME_MAX_LENGTH);
        }

        return $name;
    }
}
