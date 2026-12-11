<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Exception\CategoryException;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;

final readonly class UpdateCategory
{
    public function __construct(
        private CategoryRepository $categories,
        private EquipmentRepository $equipment,
    ) {
    }

    /**
     * @throws CategoryException when the processing mode changes and the category has equipment (ADR 0012)
     */
    public function __invoke(
        AssociationId $associationId,
        CategoryId $id,
        string $name,
        ProcessingMode $processingMode,
        ?string $description,
    ): Category {
        $category = $this->categories->get($associationId, $id);
        $category->rename($name);
        if ($processingMode !== $category->processingMode) {
            if ($this->equipment->existsInCategory($associationId, $id)) {
                throw CategoryException::processingModeLocked();
            }
            $category->changeProcessingMode($processingMode);
        }
        $category->describe($description);
        $this->categories->save($category);

        return $category;
    }
}
