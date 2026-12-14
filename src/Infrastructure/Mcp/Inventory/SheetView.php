<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Inventory;

use App\Domain\Model\InventorySheet;

final readonly class SheetView
{
    public function __construct(
        public string $id,
        /** draft or validated */
        public string $status,
        public ?string $unitId,
        public ?string $unitLabel,
        public ?int $quantity,
        public ?string $state,
        public ?string $comment,
        public bool $hasPhoto,
    ) {
    }

    public static function fromSheet(InventorySheet $sheet): self
    {
        return new self(
            (string) $sheet->id,
            $sheet->status->value,
            null === $sheet->unit ? null : (string) $sheet->unit->id,
            $sheet->unit?->label,
            $sheet->quantity,
            $sheet->state?->value,
            $sheet->comment,
            null !== $sheet->photoPath,
        );
    }
}
