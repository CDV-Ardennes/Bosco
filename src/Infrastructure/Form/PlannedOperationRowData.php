<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\MaintenanceOperation;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One planned operation in the form that records a maintenance: the admin ticks it when it was done. The note of the
 * planned operation is the default remark.
 */
final class PlannedOperationRowData
{
    public bool $done = false;

    public ?string $remark;

    /** In euro cents. */
    #[Assert\PositiveOrZero]
    public ?int $cost = null;

    public function __construct(public readonly MaintenanceOperation $operation)
    {
        $this->remark = $operation->remark;
    }
}
