<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\Maintenance;
use App\Domain\Model\User;
use App\Domain\ValueObject\Performer;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The data of the form that records a maintenance, or changes one. The performer is a member, or a typed name.
 */
final class MaintenanceData
{
    #[Assert\NotNull(message: 'Enter the date.')]
    #[Assert\LessThanOrEqual('today', message: 'The date of a maintenance cannot be after today.')]
    public ?\DateTimeImmutable $date = null;

    public ?User $performerMember = null;

    #[Assert\Length(max: Performer::NAME_MAX_LENGTH, normalizer: 'trim')]
    public ?string $performerName = null;

    public ?string $comment = null;

    /**
     * The planned operations of the item, when a maintenance is recorded.
     *
     * @var list<PlannedOperationRowData>
     */
    #[Assert\Valid]
    public array $plannedOperations = [];

    /**
     * The extra operations of a new maintenance, or the operations of the edited one.
     *
     * @var array<int, MaintenanceOperationData>
     */
    #[Assert\Valid]
    public array $operations = [];

    public static function fromMaintenance(Maintenance $maintenance): self
    {
        $data = new self();
        $data->date = $maintenance->date;
        $data->performerMember = $maintenance->performer;
        $data->performerName = $maintenance->performerName;
        $data->comment = $maintenance->comment;
        $data->operations = array_map(MaintenanceOperationData::fromOperation(...), $maintenance->operations());

        return $data;
    }

    #[Assert\Callback]
    public function validatePerformer(ExecutionContextInterface $context): void
    {
        $hasName = '' !== trim($this->performerName ?? '');
        if (null === $this->performerMember && !$hasName) {
            $context->buildViolation('Choose a member or enter the name of the performer.')
                ->atPath('performerMember')
                ->addViolation();
        }
        if (null !== $this->performerMember && $hasName) {
            $context->buildViolation('Choose a member or enter a name, not both.')
                ->atPath('performerName')
                ->addViolation();
        }
    }

    #[Assert\Callback]
    public function validateOperations(ExecutionContextInterface $context): void
    {
        if ([] === $this->doneOperations() && [] === $this->filledOperations()) {
            $context->buildViolation('Tick or add at least one operation.')->addViolation();
        }
    }

    /**
     * Builds the performer from valid data.
     */
    public function performer(): Performer
    {
        return null !== $this->performerMember ? Performer::member($this->performerMember) : Performer::named((string) $this->performerName);
    }

    /**
     * @return list<PlannedOperationRowData> the planned operations that the admin ticked
     */
    public function doneOperations(): array
    {
        return array_values(array_filter($this->plannedOperations, static fn (PlannedOperationRowData $row): bool => $row->done));
    }

    /**
     * @return list<MaintenanceOperationData> the operation rows that are not left empty
     */
    public function filledOperations(): array
    {
        return array_values(array_filter($this->operations, static fn (MaintenanceOperationData $row): bool => !$row->isEmpty()));
    }
}
