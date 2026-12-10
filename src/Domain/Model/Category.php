<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\CategoryException;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Clock\Clock;

/**
 * A category of equipment of an association. Its processing mode says how the equipment is tracked.
 *
 * The name is unique in the association, without regard to case. The form validation checks this rule,
 * the domain and the database don't (ADR 0009).
 */
#[Entity]
#[Table(name: 'category')]
class Category
{
    public const int NAME_MAX_LENGTH = 100;

    #[Id]
    #[Column(type: 'category_id')]
    public private(set) CategoryId $id;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Association $association;

    public AssociationId $associationId {
        get => $this->association->id;
    }

    #[Column(length: self::NAME_MAX_LENGTH)]
    public private(set) string $name;

    #[Column(length: 16, enumType: ProcessingMode::class)]
    public private(set) ProcessingMode $processingMode;

    #[Column(type: 'text', nullable: true)]
    public private(set) ?string $description;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    public function __construct(
        Association $association,
        string $name,
        ProcessingMode $processingMode,
        ?string $description = null,
    ) {
        $this->id = CategoryId::create();
        $this->association = $association;
        $this->name = self::validName($name);
        $this->processingMode = $processingMode;
        $this->description = self::normalizedDescription($description);
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    public function rename(string $name): void
    {
        $this->name = self::validName($name);
        $this->touch();
    }

    public function changeProcessingMode(ProcessingMode $processingMode): void
    {
        $this->processingMode = $processingMode;
        $this->touch();
    }

    /**
     * @param string|null $description null or an empty string removes the description
     */
    public function describe(?string $description): void
    {
        $this->description = self::normalizedDescription($description);
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = Clock::get()->now();
    }

    private static function validName(string $name): string
    {
        $name = trim($name);
        if ('' === $name) {
            throw CategoryException::emptyName();
        }
        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw CategoryException::nameTooLong(self::NAME_MAX_LENGTH);
        }

        return $name;
    }

    private static function normalizedDescription(?string $description): ?string
    {
        $description = trim($description ?? '');

        return '' === $description ? null : $description;
    }
}
