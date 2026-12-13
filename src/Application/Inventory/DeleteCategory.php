<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Model\InventorySheet;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;

/**
 * Deletes a category. The database deletes its equipment and their inventory sessions, and this use case deletes the
 * photos of the sessions.
 */
final readonly class DeleteCategory
{
    public function __construct(
        private CategoryRepository $categoryRepository,
        private EquipmentRepository $equipmentRepository,
        private PhotoStorage $photoStorage,
    ) {
    }

    public function __invoke(AssociationId $associationId, CategoryId $id): void
    {
        $category = $this->categoryRepository->get($associationId, $id);
        $photoDirectories = array_map(
            InventorySheet::equipmentPhotoDirectory(...),
            $this->equipmentRepository->listByAssociation($associationId, $category->id),
        );

        $this->categoryRepository->remove($category);
        foreach ($photoDirectories as $photoDirectory) {
            $this->photoStorage->deleteDirectory($photoDirectory);
        }
    }
}
