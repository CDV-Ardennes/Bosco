<?php
declare(strict_types=1);

namespace App\Application\UsageGuide;

use App\Domain\Exception\EquipmentException;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\UsageGuideTextRepository;
use App\Domain\Service\DocumentStorage;
use App\Domain\Service\TransactionRunner;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;

final readonly class RemoveUsageGuide
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private UsageGuideTextRepository $usageGuideTextRepository,
        private DocumentStorage $documentStorage,
        private TransactionRunner $transactionRunner,
    ) {
    }

    /**
     * Does nothing when the equipment has no guide.
     *
     * @throws EquipmentException when the equipment is not found
     */
    public function __invoke(AssociationId $associationId, EquipmentId $id): void
    {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        $removed = $equipment->removeUsageGuide();
        if (null === $removed) {
            return;
        }

        $this->transactionRunner->run(function () use ($associationId, $equipment, $removed): void {
            $this->equipmentRepository->save($equipment);
            $this->usageGuideTextRepository->removeByGuidePath($associationId, $removed);
        });
        $this->documentStorage->delete($removed);
    }
}
