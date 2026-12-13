<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\InventoryException;
use App\Domain\ValueObject\Id\InventorySheetId;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Doctrine\ORM\Mapping\UniqueConstraint;
use Symfony\Component\Clock\Clock;

/**
 * The result of the inventory of one item (ADR 0014): the counted quantity for the Quantity mode, the state found for
 * a unit (Pooled mode) or for the equipment (Individual mode), with an optional comment and photo.
 *
 * Only the Inventory aggregate creates and changes its sheets.
 */
#[Entity]
#[Table(name: 'inventory_sheet')]
#[UniqueConstraint(name: 'inventory_sheet_unit', columns: ['inventory_id', 'equipment_unit_id'])]
class InventorySheet
{
    #[Id]
    #[Column(type: 'inventory_sheet_id')]
    public private(set) InventorySheetId $id;

    #[ManyToOne(targetEntity: Inventory::class, inversedBy: 'sheets')]
    #[JoinColumn(name: 'inventory_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Inventory $inventory;

    /** Set for the Pooled mode only. */
    #[ManyToOne(targetEntity: EquipmentUnit::class)]
    #[JoinColumn(name: 'equipment_unit_id', onDelete: 'CASCADE')]
    public private(set) ?EquipmentUnit $unit;

    #[Column(length: 16, enumType: InventorySheetStatus::class)]
    public private(set) InventorySheetStatus $status;

    /** The counted quantity, set for the Quantity mode only. */
    #[Column(nullable: true)]
    public private(set) ?int $quantity;

    /** The state found, set for the Pooled and Individual modes. */
    #[Column(length: 16, nullable: true, enumType: EquipmentState::class)]
    public private(set) ?EquipmentState $state;

    #[Column(type: 'text', nullable: true)]
    public private(set) ?string $comment;

    /** The path of the photo in the PhotoStorage. */
    #[Column(nullable: true)]
    public private(set) ?string $photoPath = null;

    /** The last user who saved or validated the sheet. Null when that user is deleted. */
    #[ManyToOne(targetEntity: User::class)]
    #[JoinColumn(name: 'actor_id', onDelete: 'SET NULL')]
    public private(set) ?User $actor;

    #[Column(type: 'datetime_immutable', nullable: true)]
    public private(set) ?\DateTimeImmutable $validatedAt = null;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    /**
     * @internal use Inventory::recordSheet()
     */
    public function __construct(Inventory $inventory, ?EquipmentUnit $unit, ?int $quantity, ?EquipmentState $state, ?string $comment, User $actor)
    {
        $this->id = InventorySheetId::create();
        $this->inventory = $inventory;
        $this->unit = $unit;
        $this->status = InventorySheetStatus::Draft;
        $this->quantity = $quantity;
        $this->state = $state;
        $this->comment = self::normalizeComment($comment);
        $this->actor = $actor;
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    /**
     * The directory of the photos of the sheets of an equipment.
     */
    public static function equipmentPhotoDirectory(Equipment $equipment): string
    {
        return $equipment->association->id.'/'.$equipment->id;
    }

    /**
     * The directory of the photos of the sheets of a unit, inside the directory of its equipment.
     */
    public static function unitPhotoDirectory(EquipmentUnit $unit): string
    {
        return self::equipmentPhotoDirectory($unit->equipment).'/'.$unit->id;
    }

    /**
     * The path where the photo of this sheet goes, with the extension of the uploaded file.
     */
    public function photoPathFor(string $extension): string
    {
        $directory = null === $this->unit ? self::equipmentPhotoDirectory($this->inventory->equipment) : self::unitPhotoDirectory($this->unit);

        return $directory.'/'.$this->id.'.'.strtolower($extension);
    }

    public function isDraft(): bool
    {
        return InventorySheetStatus::Draft === $this->status;
    }

    /**
     * @internal use Inventory::updateDraft()
     */
    public function update(?int $quantity, ?EquipmentState $state, ?string $comment, User $actor): void
    {
        $this->assertDraft();
        $this->quantity = $quantity;
        $this->state = $state;
        $this->comment = self::normalizeComment($comment);
        $this->actor = $actor;
        $this->touch();
    }

    /**
     * @internal use Inventory::attachPhoto()
     */
    public function attachPhoto(string $path): ?string
    {
        $this->assertDraft();
        $previous = $this->photoPath;
        $this->photoPath = $path;
        $this->touch();

        return $previous;
    }

    /**
     * @internal use Inventory::validateSheet()
     */
    public function validate(User $actor): void
    {
        $this->assertDraft();
        $this->status = InventorySheetStatus::Validated;
        $this->actor = $actor;
        $this->validatedAt = Clock::get()->now();
        $this->touch();
    }

    private function assertDraft(): void
    {
        if (!$this->isDraft()) {
            throw InventoryException::sheetNotDraft();
        }
    }

    private static function normalizeComment(?string $comment): ?string
    {
        $comment = trim($comment ?? '');

        return '' === $comment ? null : $comment;
    }

    private function touch(): void
    {
        $this->updatedAt = Clock::get()->now();
    }
}
