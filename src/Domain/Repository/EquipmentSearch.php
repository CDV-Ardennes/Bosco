<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\ValueObject\Id\CategoryId;

/**
 * The filters of EquipmentRepository::search(). A null filter selects everything.
 */
final readonly class EquipmentSearch
{
    /**
     * @param EquipmentState|null $state the state of the equipment, or of at least one unit of a pooled equipment
     * @param string|null         $query searched without regard to case in the name, the internal reference, the
     *                                   serial number, the location, the attribute values (ADR 0027), and the
     *                                   labels and the attribute values of the units
     */
    public function __construct(
        public ?CategoryId $categoryId = null,
        public ?ProcessingMode $processingMode = null,
        public ?EquipmentState $state = null,
        public ?string $query = null,
    ) {
    }
}
