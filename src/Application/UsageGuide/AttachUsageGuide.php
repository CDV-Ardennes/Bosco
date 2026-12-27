<?php
declare(strict_types=1);

namespace App\Application\UsageGuide;

use App\Application\UsageGuide\Message\ExtractUsageGuideText;
use App\Domain\Exception\EquipmentException;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\UsageGuideTextRepository;
use App\Domain\Service\DocumentStorage;
use App\Domain\Service\TransactionRunner;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Attaches a usage guide to an equipment, or replaces it, and starts the extraction of its text in the worker (ADR 0037).
 */
final readonly class AttachUsageGuide
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private UsageGuideTextRepository $usageGuideTextRepository,
        private DocumentStorage $documentStorage,
        private TransactionRunner $transactionRunner,
        private MessageBusInterface $bus,
    ) {
    }

    /**
     * @param string $pdf the bytes of the file
     *
     * @throws EquipmentException when the equipment is not found
     */
    public function __invoke(AssociationId $associationId, EquipmentId $id, string $pdf): void
    {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        $path = $equipment->newUsageGuidePath();
        $this->documentStorage->store($path, $pdf);

        try {
            $replaced = $equipment->attachUsageGuide($path);
            // The transport of the messages is in the same database: the message is sent only when the guide is saved.
            $this->transactionRunner->run(function () use ($associationId, $equipment, $path, $replaced): void {
                $this->equipmentRepository->save($equipment);
                if (null !== $replaced) {
                    $this->usageGuideTextRepository->removeByGuidePath($associationId, $replaced);
                }
                $this->bus->dispatch(new ExtractUsageGuideText((string) $associationId, (string) $equipment->id, $path));
            });
        } catch (\Throwable $e) {
            $this->documentStorage->delete($path);

            throw $e;
        }

        if (null !== $replaced) {
            $this->documentStorage->delete($replaced);
        }
    }
}
