<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\DefectReportException;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\DefectReportId;
use App\Domain\ValueObject\Reporter;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Clock\Clock;

/**
 * A defect that someone reported on a piece of equipment, or on a unit of a pooled equipment, through the public form
 * (ADR 0017). A member of the association then acknowledges or ignores it.
 *
 * The report doesn't change the equipment: the use case that acknowledges it can put the item out of service, because
 * an aggregate never changes another aggregate (ADR 0004).
 */
#[Entity]
#[Table(name: 'defect_report')]
class DefectReport
{
    public const int TITLE_MAX_LENGTH = 150;

    #[Id]
    #[Column(type: 'defect_report_id')]
    public private(set) DefectReportId $id;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Association $association;

    #[ManyToOne(targetEntity: Equipment::class)]
    #[JoinColumn(name: 'equipment_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Equipment $equipment;

    /** Set for the Pooled mode only, when the reporter chose a unit. */
    #[ManyToOne(targetEntity: EquipmentUnit::class)]
    #[JoinColumn(name: 'equipment_unit_id', onDelete: 'CASCADE')]
    public private(set) ?EquipmentUnit $unit;

    #[Column(length: 16, enumType: DefectReportStatus::class)]
    public private(set) DefectReportStatus $status;

    #[Column(length: self::TITLE_MAX_LENGTH)]
    public private(set) string $title;

    #[Column(type: 'text')]
    public private(set) string $description;

    /** The path of the photo in the PhotoStorage. */
    #[Column(nullable: true)]
    public private(set) ?string $photoPath = null;

    #[Column(length: Reporter::NAME_MAX_LENGTH)]
    public private(set) string $reporterFirstName;

    #[Column(length: Reporter::NAME_MAX_LENGTH)]
    public private(set) string $reporterLastName;

    #[Column(type: 'email', length: 180)]
    public private(set) Email $reporterEmail;

    #[Column(length: Reporter::PHONE_MAX_LENGTH, nullable: true)]
    public private(set) ?string $reporterPhone;

    /** The member who acknowledged or ignored the report. Null when that user is deleted. */
    #[ManyToOne(targetEntity: User::class)]
    #[JoinColumn(name: 'processed_by_id', onDelete: 'SET NULL')]
    public private(set) ?User $processedBy = null;

    #[Column(type: 'datetime_immutable', nullable: true)]
    public private(set) ?\DateTimeImmutable $processedAt = null;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    private function __construct(Equipment $equipment, ?EquipmentUnit $unit, string $title, string $description, Reporter $reporter)
    {
        $this->id = DefectReportId::create();
        $this->association = $equipment->association;
        $this->equipment = $equipment;
        $this->unit = $unit;
        $this->status = DefectReportStatus::Pending;
        $this->title = self::requiredText($title, 'title', self::TITLE_MAX_LENGTH);
        $this->description = self::requiredText($description, 'description');
        $this->reporterFirstName = $reporter->firstName;
        $this->reporterLastName = $reporter->lastName;
        $this->reporterEmail = $reporter->email;
        $this->reporterPhone = $reporter->phone;
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    /**
     * Records a pending report. A unit can be given for a pooled equipment only.
     *
     * @throws DefectReportException when the unit doesn't belong to the equipment, or the item is decommissioned
     */
    public static function submit(Equipment $equipment, ?EquipmentUnit $unit, string $title, string $description, Reporter $reporter): self
    {
        self::assertReportable($equipment, $unit);

        return new self($equipment, $unit, $title, $description, $reporter);
    }

    /**
     * Whether the item can be reported: a pooled equipment without a unit always can, a unit or an equipment with a
     * state can when it is not decommissioned.
     */
    public static function canReport(Equipment $equipment, ?EquipmentUnit $unit): bool
    {
        try {
            self::assertReportable($equipment, $unit);
        } catch (DefectReportException) {
            return false;
        }

        return true;
    }

    /**
     * The units that a reporter can choose for a pooled equipment: the units that are not decommissioned.
     *
     * @return list<EquipmentUnit> sorted by label
     */
    public static function reportableUnits(Equipment $equipment): array
    {
        if (ProcessingMode::Pooled !== $equipment->category->processingMode) {
            return [];
        }

        return array_values(array_filter(
            $equipment->units(),
            static fn (EquipmentUnit $unit): bool => EquipmentState::Decommissioned !== $unit->state,
        ));
    }

    public function isPending(): bool
    {
        return DefectReportStatus::Pending === $this->status;
    }

    /**
     * Whether the acknowledgement can put the reported item out of service: an individual equipment or a unit, with a
     * transition to OutOfService. A Quantity equipment has one state for all its items, so it is never put out of
     * service from a report.
     */
    public function canPutOutOfService(): bool
    {
        $state = match (true) {
            null !== $this->unit => $this->unit->state,
            ProcessingMode::Individual === $this->equipment->category->processingMode => $this->equipment->state,
            default => null,
        };

        return null !== $state && $state->canReach(EquipmentState::OutOfService);
    }

    /**
     * The path where the photo of this report goes, with the extension of the uploaded file. It is inside the photo
     * directory of the equipment or of the unit, so that deleting them deletes the photo.
     */
    public function photoPathFor(string $extension): string
    {
        $directory = null === $this->unit ? InventorySheet::equipmentPhotoDirectory($this->equipment) : InventorySheet::unitPhotoDirectory($this->unit);

        return $directory.'/defect-reports/'.$this->id.'.'.strtolower($extension);
    }

    public function attachPhoto(string $path): void
    {
        $this->photoPath = $path;
        $this->touch();
    }

    /**
     * @throws DefectReportException when the report is already acknowledged or ignored
     */
    public function acknowledge(User $member): void
    {
        $this->process(DefectReportStatus::Acknowledged, $member);
    }

    /**
     * @throws DefectReportException when the report is already acknowledged or ignored
     */
    public function ignore(User $member): void
    {
        $this->process(DefectReportStatus::Ignored, $member);
    }

    private function process(DefectReportStatus $status, User $member): void
    {
        if (!$this->isPending()) {
            throw DefectReportException::alreadyProcessed();
        }

        $this->status = $status;
        $this->processedBy = $member;
        $this->processedAt = Clock::get()->now();
        $this->touch();
    }

    private static function assertReportable(Equipment $equipment, ?EquipmentUnit $unit): void
    {
        if (null !== $unit) {
            if (ProcessingMode::Pooled !== $equipment->category->processingMode || !$unit->equipment->id->value->equals($equipment->id->value)) {
                throw DefectReportException::unitNotAllowed();
            }
            if (EquipmentState::Decommissioned === $unit->state) {
                throw DefectReportException::unitDecommissioned();
            }

            return;
        }

        if (EquipmentState::Decommissioned === $equipment->state) {
            throw DefectReportException::equipmentDecommissioned();
        }
    }

    private static function requiredText(string $value, string $field, ?int $maxLength = null): string
    {
        $value = trim($value);
        if ('' === $value) {
            throw DefectReportException::emptyText($field);
        }
        if (null !== $maxLength && mb_strlen($value) > $maxLength) {
            throw DefectReportException::textTooLong($field, $maxLength);
        }

        return $value;
    }

    private function touch(): void
    {
        $this->updatedAt = Clock::get()->now();
    }
}
