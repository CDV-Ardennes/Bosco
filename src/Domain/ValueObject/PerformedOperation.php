<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\MaintenanceOperation;

/**
 * The name, remark and cost of an operation done in a maintenance. An empty remark is no remark.
 */
final readonly class PerformedOperation
{
    public string $name;
    public ?string $remark;

    /**
     * @param int|null $cost in euro cents
     *
     * @throws MaintenanceException when the name is empty or too long, or the cost is negative
     */
    public function __construct(string $name, ?string $remark = null, public ?int $cost = null)
    {
        $this->name = MaintenanceOperation::validName($name);
        $this->remark = MaintenanceOperation::validRemark($remark);
        MaintenanceOperation::validCost($cost);
    }
}
