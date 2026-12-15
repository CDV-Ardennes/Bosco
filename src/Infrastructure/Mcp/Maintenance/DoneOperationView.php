<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use App\Domain\Model\MaintenanceOperation;

final readonly class DoneOperationView
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $remark,
        /** in euro cents */
        public ?int $cost,
    ) {
    }

    public static function fromOperation(MaintenanceOperation $operation): self
    {
        return new self((string) $operation->id, $operation->name, $operation->remark, $operation->cost);
    }
}
