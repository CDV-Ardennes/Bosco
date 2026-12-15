<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\MaintenanceOperation;
use App\Domain\ValueObject\PerformedOperation;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One operation row of the maintenance form: an extra operation, or an operation of the maintenance that is edited.
 */
final class MaintenanceOperationData
{
    /** The id of an operation of the edited maintenance. Null for a new operation. */
    public ?string $id = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: MaintenanceOperation::NAME_MAX_LENGTH, normalizer: 'trim')]
    public ?string $name = null;

    public ?string $remark = null;

    /** In euro cents. */
    #[Assert\PositiveOrZero]
    public ?int $cost = null;

    public static function fromOperation(MaintenanceOperation $operation): self
    {
        $data = new self();
        $data->id = (string) $operation->id;
        $data->name = $operation->name;
        $data->remark = $operation->remark;
        $data->cost = $operation->cost;

        return $data;
    }

    public function isEmpty(): bool
    {
        return null === $this->id && '' === trim($this->name ?? '') && '' === trim($this->remark ?? '') && null === $this->cost;
    }

    /**
     * Builds the operation from valid data.
     */
    public function performedOperation(): PerformedOperation
    {
        return new PerformedOperation((string) $this->name, $this->remark, $this->cost);
    }
}
