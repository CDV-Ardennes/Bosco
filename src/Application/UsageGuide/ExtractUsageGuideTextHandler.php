<?php
declare(strict_types=1);

namespace App\Application\UsageGuide;

use App\Application\UsageGuide\Message\ExtractUsageGuideText;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\UsageGuideText;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\UsageGuideTextRepository;
use App\Domain\Service\DocumentStorage;
use App\Domain\Service\PdfTextExtractor;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ExtractUsageGuideTextHandler
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private UsageGuideTextRepository $usageGuideTextRepository,
        private DocumentStorage $documentStorage,
        private PdfTextExtractor $pdfTextExtractor,
    ) {
    }

    public function __invoke(ExtractUsageGuideText $message): void
    {
        $associationId = new AssociationId($message->associationId);
        try {
            $equipment = $this->equipmentRepository->get($associationId, new EquipmentId($message->equipmentId));
        } catch (EquipmentException) {
            return;
        }

        // The guide was replaced or removed, or its extraction has already started.
        if ($equipment->usageGuidePath !== $message->guidePath || null !== $this->usageGuideTextRepository->find($associationId, $message->guidePath)) {
            return;
        }

        $stream = $this->documentStorage->read($message->guidePath);
        try {
            $pdf = (string) stream_get_contents($stream);
        } finally {
            fclose($stream);
        }

        // Saved before the extraction: a PDF that exhausts the memory kills the worker, and Messenger delivers the
        // message again. The second delivery then finds this text and stops.
        $text = new UsageGuideText($equipment);
        $this->usageGuideTextRepository->save($text);

        $text->record($this->pdfTextExtractor->extract($pdf));
        $this->usageGuideTextRepository->save($text);
    }
}
