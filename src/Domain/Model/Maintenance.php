<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\MaintenanceException;
use App\Domain\ValueObject\Id\MaintenanceId;
use App\Domain\ValueObject\Id\MaintenanceOperationId;
use App\Domain\ValueObject\PerformedOperation;
use App\Domain\ValueObject\Performer;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping\OrderBy;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Clock\Clock;

/**
 * Work done on an equipment, or on a unit of a pooled equipment, on one day, by one performer (ADR 0026). It has at
 * least one operation. Its total cost is the sum of the costs of its operations.
 *
 * A maintenance doesn't change the state of the equipment or of the unit.
 */
#[Entity]
#[Table(name: 'maintenance')]
#[Index(name: 'maintenance_association_date', columns: ['association_id', 'date'])]
class Maintenance
{
    #[Id]
    #[Column(type: 'maintenance_id')]
    public private(set) MaintenanceId $id;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Association $association;

    #[ManyToOne(targetEntity: Equipment::class)]
    #[JoinColumn(name: 'equipment_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Equipment $equipment;

    /** Set for the Pooled mode only, when the maintenance targets one unit. */
    #[ManyToOne(targetEntity: EquipmentUnit::class)]
    #[JoinColumn(name: 'equipment_unit_id', onDelete: 'CASCADE')]
    public private(set) ?EquipmentUnit $unit;

    /** The day of the work. Never after today. */
    #[Column(type: 'date_immutable')]
    public private(set) \DateTimeImmutable $date;

    /** The member who did the work. Null when the performer is a typed name, or when the member is deleted. */
    #[ManyToOne(targetEntity: User::class)]
    #[JoinColumn(name: 'performer_id', onDelete: 'SET NULL')]
    public private(set) ?User $performer = null;

    /** The performer typed as free text, such as a garage. Null when the performer is a member. */
    #[Column(length: Performer::NAME_MAX_LENGTH, nullable: true)]
    public private(set) ?string $performerName = null;

    #[Column(type: 'text', nullable: true)]
    public private(set) ?string $comment;

    /** @var Collection<int, MaintenanceOperation> */
    #[OneToMany(targetEntity: MaintenanceOperation::class, mappedBy: 'maintenance', cascade: ['persist'], orphanRemoval: true)]
    #[OrderBy(['id' => 'ASC'])]
    private Collection $operations;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    private function __construct(Equipment $equipment, ?EquipmentUnit $unit, \DateTimeImmutable $date, Performer $performer, ?string $comment)
    {
        if (null !== $unit && (ProcessingMode::Pooled !== $equipment->category->processingMode || !$unit->equipment->id->value->equals($equipment->id->value))) {
            throw MaintenanceException::unitNotAllowed();
        }

        $this->id = MaintenanceId::create();
        $this->association = $equipment->association;
        $this->equipment = $equipment;
        $this->unit = $unit;
        $this->operations = new ArrayCollection();
        $this->date = self::validDate($date);
        $this->applyPerformer($performer);
        $this->comment = MaintenanceOperation::validRemark($comment);
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    /**
     * Records the work done on an item. The planned operations join the maintenance and take its date, with their
     * remark and cost. The extra operations are created in the maintenance.
     *
     * @param list<array{operation: MaintenanceOperation, remark: ?string, cost: ?int}> $plannedOperations the cost in euro cents
     * @param list<PerformedOperation>                                                  $extraOperations
     *
     * @throws MaintenanceException when the date is after today, there is no operation, a planned operation is done or
     *                              targets another item, or the performer is a member of another association
     */
    public static function record(
        Equipment $equipment,
        ?EquipmentUnit $unit,
        \DateTimeImmutable $date,
        Performer $performer,
        ?string $comment,
        array $plannedOperations,
        array $extraOperations,
    ): self {
        if ([] === $plannedOperations && [] === $extraOperations) {
            throw MaintenanceException::noOperation();
        }

        $maintenance = new self($equipment, $unit, $date, $performer, $comment);
        // Checks every planned operation before one of them changes.
        foreach ($plannedOperations as ['operation' => $operation, 'cost' => $cost]) {
            MaintenanceOperation::validCost($cost);
            if (!$operation->isPlanned()) {
                throw MaintenanceException::operationNotPlanned();
            }
            if (!$operation->hasTargetOf($maintenance)) {
                throw MaintenanceException::operationOfAnotherItem();
            }
        }
        foreach ($plannedOperations as ['operation' => $operation, 'remark' => $remark, 'cost' => $cost]) {
            $operation->join($maintenance, $remark, $cost);
            $maintenance->operations->add($operation);
        }
        foreach ($extraOperations as $extraOperation) {
            $maintenance->operations->add(MaintenanceOperation::performedIn($maintenance, $extraOperation));
        }

        return $maintenance;
    }

    /**
     * Changes the maintenance. The operations whose id is a key of $operations are kept and changed, the others are
     * deleted, and $newOperations are added. A new date moves every operation.
     *
     * @param array<string, PerformedOperation> $operations    by id of the operation
     * @param list<PerformedOperation>          $newOperations
     *
     * @throws MaintenanceException when the date is after today, no operation is left, an id is not an operation of
     *                              this maintenance, or the performer is a member of another association
     */
    public function revise(\DateTimeImmutable $date, Performer $performer, ?string $comment, array $operations, array $newOperations): void
    {
        $byId = [];
        foreach ($this->operations as $operation) {
            $byId[(string) $operation->id] = $operation;
        }
        foreach (array_keys($operations) as $id) {
            if (!isset($byId[$id])) {
                throw MaintenanceException::operationNotInMaintenance(new MaintenanceOperationId($id));
            }
        }
        if ([] === $operations && [] === $newOperations) {
            throw MaintenanceException::noOperation();
        }

        $date = self::validDate($date);
        $this->assertPerformerOfAssociation($performer);

        $this->date = $date;
        $this->applyPerformer($performer);
        $this->comment = MaintenanceOperation::validRemark($comment);

        foreach ($byId as $id => $operation) {
            if (!isset($operations[$id])) {
                $this->operations->removeElement($operation);
                continue;
            }
            $operation->revise($operations[$id]);
            $operation->moveTo($this->date);
        }
        foreach ($newOperations as $newOperation) {
            $this->operations->add(MaintenanceOperation::performedIn($this, $newOperation));
        }

        $this->updatedAt = Clock::get()->now();
    }

    /**
     * @return list<MaintenanceOperation> in the order they were created
     */
    public function operations(): array
    {
        return array_values($this->operations->toArray());
    }

    /**
     * The sum of the costs of the operations. An operation with no cost counts 0.
     *
     * @return int in euro cents
     */
    public function totalCost(): int
    {
        return array_sum(array_map(static fn (MaintenanceOperation $operation): int => $operation->cost ?? 0, $this->operations()));
    }

    private function assertPerformerOfAssociation(Performer $performer): void
    {
        if (null !== $performer->member && !$performer->member->association?->id->value->equals($this->association->id->value)) {
            throw MaintenanceException::performerOfAnotherAssociation();
        }
    }

    private function applyPerformer(Performer $performer): void
    {
        $this->assertPerformerOfAssociation($performer);
        $this->performer = $performer->member;
        $this->performerName = $performer->name;
    }

    private static function validDate(\DateTimeImmutable $date): \DateTimeImmutable
    {
        $date = $date->setTime(0, 0);
        $today = Clock::get()->now()->setTimezone($date->getTimezone())->setTime(0, 0);
        if ($date > $today) {
            throw MaintenanceException::dateInFuture();
        }

        return $date;
    }
}
