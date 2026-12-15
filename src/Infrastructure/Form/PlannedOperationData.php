<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\MaintenanceOperation;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The data of the form that plans an operation, or changes a planned operation.
 */
final class PlannedOperationData
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: MaintenanceOperation::NAME_MAX_LENGTH, normalizer: 'trim')]
    public ?string $name = null;

    #[Assert\NotNull(message: 'Enter the date.')]
    public ?\DateTimeImmutable $date = null;

    public ?string $note = null;

    public static function fromOperation(MaintenanceOperation $operation): self
    {
        $data = new self();
        $data->name = $operation->name;
        $data->date = $operation->date;
        $data->note = $operation->remark;

        return $data;
    }
}
