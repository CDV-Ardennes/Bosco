<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\MaintenanceException;
use App\Domain\ValueObject\Id\MaintenanceOperationId;
use App\Domain\ValueObject\PerformedOperation;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Clock\Clock;

/**
 * One step of the maintenance of an equipment, or of a unit of a pooled equipment, such as an oil change (ADR 0026).
 *
 * A planned operation belongs to no maintenance, and is an aggregate of its own. When a maintenance records it, it
 * joins the maintenance and takes its date: from then on, only the Maintenance aggregate changes it.
 */
#[Entity]
#[Table(name: 'maintenance_operation')]
#[Index(name: 'maintenance_operation_association_date', columns: ['association_id', 'date'])]
class MaintenanceOperation
{
    public const int NAME_MAX_LENGTH = 100;

    #[Id]
    #[Column(type: 'maintenance_operation_id')]
    public private(set) MaintenanceOperationId $id;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Association $association;

    #[ManyToOne(targetEntity: Equipment::class)]
    #[JoinColumn(name: 'equipment_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Equipment $equipment;

    /** Set for the Pooled mode only, when the operation targets one unit. */
    #[ManyToOne(targetEntity: EquipmentUnit::class)]
    #[JoinColumn(name: 'equipment_unit_id', onDelete: 'CASCADE')]
    public private(set) ?EquipmentUnit $unit;

    /** Null while the operation is planned. */
    #[ManyToOne(targetEntity: Maintenance::class, inversedBy: 'operations')]
    #[JoinColumn(name: 'maintenance_id', onDelete: 'CASCADE')]
    public private(set) ?Maintenance $maintenance = null;

    #[Column(length: self::NAME_MAX_LENGTH)]
    public private(set) string $name;

    /** The planned date, then the date of the maintenance. */
    #[Column(type: 'date_immutable')]
    public private(set) \DateTimeImmutable $date;

    /** The note of a planned operation, then the remark of the done operation. */
    #[Column(type: 'text', nullable: true)]
    public private(set) ?string $remark;

    /** In euro cents. Set for a done operation only. */
    #[Column(nullable: true)]
    public private(set) ?int $cost = null;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    private function __construct(Equipment $equipment, ?EquipmentUnit $unit, string $name, \DateTimeImmutable $date, ?string $remark)
    {
        if (null !== $unit && (ProcessingMode::Pooled !== $equipment->category->processingMode || !$unit->equipment->id->value->equals($equipment->id->value))) {
            throw MaintenanceException::unitNotAllowed();
        }

        $this->id = MaintenanceOperationId::create();
        $this->association = $equipment->association;
        $this->equipment = $equipment;
        $this->unit = $unit;
        $this->name = self::validName($name);
        $this->date = $date->setTime(0, 0);
        $this->remark = self::validRemark($remark);
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    /**
     * Plans an operation on an equipment, or on a unit of a pooled equipment. The date can be in the past: the
     * operation is then overdue.
     *
     * @throws MaintenanceException when the unit doesn't belong to the equipment, or the name is invalid
     */
    public static function plan(Equipment $equipment, ?EquipmentUnit $unit, string $name, \DateTimeImmutable $date, ?string $note = null): self
    {
        return new self($equipment, $unit, $name, $date, $note);
    }

    /**
     * @internal use Maintenance::record() or Maintenance::revise()
     */
    public static function performedIn(Maintenance $maintenance, PerformedOperation $operation): self
    {
        $self = new self($maintenance->equipment, $maintenance->unit, $operation->name, $maintenance->date, $operation->remark);
        $self->maintenance = $maintenance;
        $self->cost = $operation->cost;

        return $self;
    }

    public function isPlanned(): bool
    {
        return null === $this->maintenance;
    }

    /**
     * Whether the operation is planned on a day before today.
     */
    public function isOverdue(\DateTimeImmutable $today): bool
    {
        return $this->isPlanned() && $this->date < $today->setTimezone($this->date->getTimezone())->setTime(0, 0);
    }

    /**
     * Changes the name, the date and the note of a planned operation.
     *
     * @throws MaintenanceException when the operation is part of a maintenance, or the name is invalid
     */
    public function reschedule(string $name, \DateTimeImmutable $date, ?string $note): void
    {
        if (!$this->isPlanned()) {
            throw MaintenanceException::operationNotPlanned();
        }

        $this->name = self::validName($name);
        $this->date = $date->setTime(0, 0);
        $this->remark = self::validRemark($note);
        $this->touch();
    }

    /**
     * Whether the operation targets the same equipment and the same unit (or no unit) as the maintenance.
     */
    public function hasTargetOf(Maintenance $maintenance): bool
    {
        if (!$this->equipment->id->value->equals($maintenance->equipment->id->value)) {
            return false;
        }

        return null === $this->unit
            ? null === $maintenance->unit
            : null !== $maintenance->unit && $this->unit->id->value->equals($maintenance->unit->id->value);
    }

    /**
     * @internal use Maintenance::record()
     *
     * @param int|null $cost in euro cents
     */
    public function join(Maintenance $maintenance, ?string $remark, ?int $cost): void
    {
        if (!$this->isPlanned()) {
            throw MaintenanceException::operationNotPlanned();
        }
        if (!$this->hasTargetOf($maintenance)) {
            throw MaintenanceException::operationOfAnotherItem();
        }

        $this->maintenance = $maintenance;
        $this->date = $maintenance->date;
        $this->remark = self::validRemark($remark);
        $this->cost = self::validCost($cost);
        $this->touch();
    }

    /**
     * @internal use Maintenance::revise()
     */
    public function revise(PerformedOperation $operation): void
    {
        $this->name = $operation->name;
        $this->remark = $operation->remark;
        $this->cost = $operation->cost;
        $this->touch();
    }

    /**
     * @internal use Maintenance::revise()
     */
    public function moveTo(\DateTimeImmutable $date): void
    {
        if ($this->date == $date) {
            return;
        }

        $this->date = $date;
        $this->touch();
    }

    /**
     * Trims the name, and checks that it is not empty and not too long.
     */
    public static function validName(string $name): string
    {
        $name = trim($name);
        if ('' === $name) {
            throw MaintenanceException::emptyText('name of the operation');
        }
        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw MaintenanceException::textTooLong('name of the operation', self::NAME_MAX_LENGTH);
        }

        return $name;
    }

    /**
     * Trims the remark. An empty remark is no remark.
     */
    public static function validRemark(?string $remark): ?string
    {
        $remark = null === $remark ? null : trim($remark);

        return '' === $remark ? null : $remark;
    }

    public static function validCost(?int $cost): ?int
    {
        if (null !== $cost && $cost < 0) {
            throw MaintenanceException::negativeCost();
        }

        return $cost;
    }

    private function touch(): void
    {
        $this->updatedAt = Clock::get()->now();
    }
}
