<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\InventoryException;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\InventorySheetId;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping\Table;
use Doctrine\ORM\Mapping\UniqueConstraint;
use Symfony\Component\Clock\Clock;

/**
 * An inventory session of one piece of equipment (ADR 0014). Each item has at most one sheet: the equipment for the
 * Quantity and Individual modes, each unit that is not decommissioned for the Pooled mode.
 *
 * The session records the sheets only. The use cases apply a validated sheet, and the closing, to the equipment,
 * because an aggregate never changes another aggregate (ADR 0004).
 */
#[Entity]
#[Table(name: 'inventory')]
// One session in progress per equipment. The predicate is written as PostgreSQL normalizes it, because
// doctrine:schema:validate compares the text of the predicates.
#[UniqueConstraint(name: 'inventory_in_progress', columns: ['equipment_id'], options: ['where' => "((status)::text = 'in_progress'::text)"])]
class Inventory
{
    #[Id]
    #[Column(type: 'inventory_id')]
    public private(set) InventoryId $id;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Association $association;

    #[ManyToOne(targetEntity: Equipment::class)]
    #[JoinColumn(name: 'equipment_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Equipment $equipment;

    #[Column(length: 16, enumType: InventoryStatus::class)]
    public private(set) InventoryStatus $status;

    #[ManyToOne(targetEntity: User::class)]
    #[JoinColumn(name: 'started_by_id', onDelete: 'SET NULL')]
    public private(set) ?User $startedBy;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $startedAt;

    #[ManyToOne(targetEntity: User::class)]
    #[JoinColumn(name: 'closed_by_id', onDelete: 'SET NULL')]
    public private(set) ?User $closedBy = null;

    #[Column(type: 'datetime_immutable', nullable: true)]
    public private(set) ?\DateTimeImmutable $closedAt = null;

    /** @var Collection<int, InventorySheet> */
    #[OneToMany(targetEntity: InventorySheet::class, mappedBy: 'inventory', cascade: ['persist'], orphanRemoval: true)]
    private Collection $sheets;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    private function __construct(Equipment $equipment, ?User $startedBy)
    {
        $this->id = InventoryId::create();
        $this->association = $equipment->association;
        $this->equipment = $equipment;
        $this->status = InventoryStatus::InProgress;
        $this->startedBy = $startedBy;
        $this->sheets = new ArrayCollection();
        $this->startedAt = $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    /**
     * Starts a session. The caller resumes the session in progress of the equipment instead, when there is one.
     *
     * @throws InventoryException when the equipment is decommissioned, or a pooled equipment has no unit to inventory
     */
    public static function start(Equipment $equipment, ?User $startedBy): self
    {
        if (ProcessingMode::Pooled === $equipment->category->processingMode) {
            if ([] === self::unitsToInventory($equipment)) {
                throw InventoryException::nothingToInventory();
            }
        } elseif (EquipmentState::Decommissioned === $equipment->state) {
            throw InventoryException::equipmentDecommissioned();
        }

        return new self($equipment, $startedBy);
    }

    /**
     * Whether the equipment has something to inventory: a state that is not decommissioned, or a unit that is not.
     */
    public static function canStart(Equipment $equipment): bool
    {
        return ProcessingMode::Pooled === $equipment->category->processingMode
            ? [] !== self::unitsToInventory($equipment)
            : EquipmentState::Decommissioned !== $equipment->state;
    }

    /**
     * The result that a unit sheet records when the unit is present: its state, or InService for a missing unit.
     */
    public static function presentState(EquipmentUnit $unit): EquipmentState
    {
        return EquipmentState::Missing === $unit->state ? EquipmentState::InService : $unit->state;
    }

    /**
     * The results that a unit sheet can record: present, or out of service (ADR 0014).
     *
     * @return list<EquipmentState>
     */
    public static function unitResults(EquipmentUnit $unit): array
    {
        $present = self::presentState($unit);

        return EquipmentState::OutOfService === $present ? [$present] : [$present, EquipmentState::OutOfService];
    }

    public function isInProgress(): bool
    {
        return InventoryStatus::InProgress === $this->status;
    }

    /**
     * @return list<InventorySheet> in the order of their creation
     */
    public function sheets(): array
    {
        $sheets = $this->sheets->toArray();
        usort($sheets, static fn (InventorySheet $a, InventorySheet $b): int => [$a->createdAt, (string) $a->id] <=> [$b->createdAt, (string) $b->id]);

        return $sheets;
    }

    /**
     * @throws InventoryException when the sheet doesn't belong to this inventory
     */
    public function sheet(InventorySheetId $sheetId): InventorySheet
    {
        return $this->sheets->findFirst(static fn (int $key, InventorySheet $sheet): bool => $sheet->id->value->equals($sheetId->value))
            ?? throw InventoryException::sheetNotFound($this->id, $sheetId);
    }

    public function hasDrafts(): bool
    {
        return $this->sheets->exists(static fn (int $key, InventorySheet $sheet): bool => $sheet->isDraft());
    }

    /**
     * The units of a pooled equipment that are not decommissioned and have no sheet in this session.
     *
     * @return list<EquipmentUnit> sorted by label
     */
    public function remainingUnits(): array
    {
        if (ProcessingMode::Pooled !== $this->equipment->category->processingMode) {
            return [];
        }

        return array_values(array_filter(
            self::unitsToInventory($this->equipment),
            fn (EquipmentUnit $unit): bool => null === $this->sheetOfUnit($unit),
        ));
    }

    /**
     * Records a draft sheet. The result depends on the processing mode: a quantity for the Quantity mode, a unit and
     * a state for the Pooled mode, a state for the Individual mode.
     *
     * @throws InventoryException when the session is closed, the item already has a sheet, or the result is not valid
     */
    public function recordSheet(?EquipmentUnit $unit, ?int $quantity, ?EquipmentState $state, ?string $comment, User $actor): InventorySheet
    {
        $this->assertInProgress();
        $this->assertResult($unit, $quantity, $state);
        if (null === $unit ? !$this->sheets->isEmpty() : null !== $this->sheetOfUnit($unit)) {
            throw InventoryException::alreadyInventoried();
        }

        $sheet = new InventorySheet($this, $unit, $quantity, $state, $comment, $actor);
        $this->sheets->add($sheet);
        $this->touch();

        return $sheet;
    }

    /**
     * Changes the result of a draft. The unit of a draft doesn't change.
     *
     * @throws InventoryException when the session is closed, the sheet is validated, or the result is not valid
     */
    public function updateDraft(InventorySheetId $sheetId, ?int $quantity, ?EquipmentState $state, ?string $comment, User $actor): InventorySheet
    {
        $this->assertInProgress();
        $sheet = $this->sheet($sheetId);
        $this->assertResult($sheet->unit, $quantity, $state);
        $sheet->update($quantity, $state, $comment, $actor);
        $this->touch();

        return $sheet;
    }

    /**
     * @return string|null the path of the photo that the new one replaces, which the caller deletes
     *
     * @throws InventoryException when the session is closed or the sheet is validated
     */
    public function attachPhoto(InventorySheetId $sheetId, string $path): ?string
    {
        $this->assertInProgress();
        $previous = $this->sheet($sheetId)->attachPhoto($path);
        $this->touch();

        return $previous;
    }

    /**
     * Validates a draft. The caller applies its result to the equipment, in the same transaction.
     *
     * @throws InventoryException when the session is closed or the sheet is already validated
     */
    public function validateSheet(InventorySheetId $sheetId, User $actor): InventorySheet
    {
        $this->assertInProgress();
        $sheet = $this->sheet($sheetId);
        $sheet->validate($actor);
        $this->touch();

        return $sheet;
    }

    /**
     * @return InventorySheet the removed draft, whose photo the caller deletes
     *
     * @throws InventoryException when the session is closed or the sheet is validated
     */
    public function removeDraft(InventorySheetId $sheetId): InventorySheet
    {
        $this->assertInProgress();
        $sheet = $this->sheet($sheetId);
        if (!$sheet->isDraft()) {
            throw InventoryException::sheetNotDraft();
        }

        $this->sheets->removeElement($sheet);
        $this->touch();

        return $sheet;
    }

    /**
     * Closes the session. For a pooled equipment, the caller marks the remaining units as missing: read
     * remainingUnits() before.
     *
     * @throws InventoryException when the session is closed or a sheet is a draft
     */
    public function close(?User $closedBy): void
    {
        $this->assertInProgress();
        if ($this->hasDrafts()) {
            throw InventoryException::draftsRemain();
        }

        $this->status = InventoryStatus::Closed;
        $this->closedBy = $closedBy;
        $this->closedAt = Clock::get()->now();
        $this->touch();
    }

    /**
     * @return list<EquipmentUnit>
     */
    private static function unitsToInventory(Equipment $equipment): array
    {
        return array_values(array_filter(
            $equipment->units(),
            static fn (EquipmentUnit $unit): bool => EquipmentState::Decommissioned !== $unit->state,
        ));
    }

    private function sheetOfUnit(EquipmentUnit $unit): ?InventorySheet
    {
        return $this->sheets->findFirst(static fn (int $key, InventorySheet $sheet): bool => null !== $sheet->unit && $sheet->unit->id->value->equals($unit->id->value));
    }

    private function assertResult(?EquipmentUnit $unit, ?int $quantity, ?EquipmentState $state): void
    {
        $processingMode = $this->equipment->category->processingMode;
        $valid = match ($processingMode) {
            ProcessingMode::Quantity => null === $unit && null !== $quantity && $quantity >= 1 && null === $state,
            ProcessingMode::Pooled => null !== $unit && null === $quantity && null !== $state,
            ProcessingMode::Individual => null === $unit && null === $quantity && null !== $state,
        };
        if (!$valid) {
            throw InventoryException::invalidResult($processingMode);
        }
        if (null === $unit) {
            return;
        }

        \assert(null !== $state);
        if (!$unit->equipment->id->value->equals($this->equipment->id->value) || EquipmentState::Decommissioned === $unit->state) {
            throw InventoryException::unitNotInventoried();
        }
        if (!\in_array($state, self::unitResults($unit), true)) {
            throw InventoryException::unitResultNotAllowed($state);
        }
    }

    private function assertInProgress(): void
    {
        if (!$this->isInProgress()) {
            throw InventoryException::closed();
        }
    }

    private function touch(): void
    {
        $this->updatedAt = Clock::get()->now();
    }
}
