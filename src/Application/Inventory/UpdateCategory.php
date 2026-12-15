<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Exception\AttributeValuesDropped;
use App\Domain\Exception\CategoryException;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Service\TransactionRunner;
use App\Domain\ValueObject\AttributeChange;
use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;

final readonly class UpdateCategory
{
    public function __construct(
        private CategoryRepository $categoryRepository,
        private EquipmentRepository $equipmentRepository,
        private TransactionRunner $transactionRunner,
    ) {
    }

    /**
     * Removing an attribute or changing its type changes the values of the equipment of the category in the same
     * transaction (ADR 0027). When this drops values, the caller confirms their number first.
     *
     * @param list<AttributeDefinition>|null $attributes     the new list of attributes, null to keep it
     * @param int                            $confirmedDrops the number of dropped values that the member confirmed
     *
     * @throws CategoryException      when the processing mode changes and the category has equipment (ADR 0012), or
     *                                two attributes have the same name
     * @throws AttributeValuesDropped when the change drops values, and their number is not $confirmedDrops
     */
    public function __invoke(
        AssociationId $associationId,
        CategoryId $id,
        string $name,
        ProcessingMode $processingMode,
        ?string $description,
        ?array $attributes = null,
        int $confirmedDrops = 0,
    ): Category {
        $category = $this->categoryRepository->get($associationId, $id);
        $change = null === $attributes ? null : AttributeChange::between($category->attributes, $attributes);
        $equipment = null === $change || $change->isEmpty() ? [] : $this->equipmentRepository->listByAssociation($associationId, $id);

        // The checks run before any change, so a refused update leaves the entities and the entity manager as they were.
        if ($processingMode !== $category->processingMode && $this->equipmentRepository->existsInCategory($associationId, $id)) {
            throw CategoryException::processingModeLocked();
        }
        $dropped = 0;
        foreach ($equipment as $item) {
            $dropped += $item->countDroppedBy($change);
        }
        if ($dropped > 0 && $dropped !== $confirmedDrops) {
            throw new AttributeValuesDropped($dropped);
        }

        return $this->transactionRunner->run(function () use ($category, $name, $processingMode, $description, $attributes, $equipment): Category {
            $category->rename($name);
            if ($processingMode !== $category->processingMode) {
                $category->changeProcessingMode($processingMode);
            }
            $category->describe($description);
            $change = null === $attributes ? null : $category->defineAttributes($attributes);
            $this->categoryRepository->save($category);

            if (null !== $change) {
                foreach ($equipment as $item) {
                    $item->applyAttributeChange($change);
                    $this->equipmentRepository->save($item);
                }
            }

            return $category;
        });
    }
}
