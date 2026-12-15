<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;

final readonly class CreateEquipment
{
    public function __construct(
        private CategoryRepository $categoryRepository,
        private EquipmentRepository $equipmentRepository,
    ) {
    }

    /**
     * @param int|null             $quantity        required for the Quantity mode, ignored otherwise
     * @param string|null          $serialNumber    used by the Individual mode only
     * @param EquipmentState       $state           the initial state, ignored for the Pooled mode
     * @param string|null          $statusComment   for an equipment that starts out of service, ignored for the Pooled mode
     * @param array<string, mixed> $attributeValues the values of the attributes of the category, by attribute id
     */
    public function __invoke(
        AssociationId $associationId,
        CategoryId $categoryId,
        EquipmentDetails $details,
        EquipmentState $state,
        ?int $quantity = null,
        ?string $serialNumber = null,
        ?string $statusComment = null,
        array $attributeValues = [],
    ): Equipment {
        $category = $this->categoryRepository->get($associationId, $categoryId);

        $equipment = match ($category->processingMode) {
            ProcessingMode::Quantity => Equipment::quantity($category, $details, $quantity ?? throw EquipmentException::invalidQuantity(), $state, $statusComment),
            ProcessingMode::Pooled => Equipment::pooled($category, $details),
            ProcessingMode::Individual => Equipment::individual($category, $details, $serialNumber, $state, $statusComment),
        };
        $equipment->changeAttributeValues($attributeValues);
        $this->equipmentRepository->save($equipment);

        return $equipment;
    }
}
