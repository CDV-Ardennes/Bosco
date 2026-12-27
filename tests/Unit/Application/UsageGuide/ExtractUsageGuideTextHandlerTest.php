<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\UsageGuide;

use App\Application\UsageGuide\ExtractUsageGuideTextHandler;
use App\Application\UsageGuide\Message\ExtractUsageGuideText;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\UsageGuideText;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\UsageGuideTextRepository;
use App\Domain\Service\DocumentStorage;
use App\Domain\Service\PdfTextExtractor;
use App\Tests\Unit\Application\Inventory\InventoryUseCaseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ExtractUsageGuideTextHandler::class)]
final class ExtractUsageGuideTextHandlerTest extends InventoryUseCaseTestCase
{
    public function testItSavesTheTextOnceBeforeTheExtractionAndOnceAfter(): void
    {
        $equipment = self::equipmentWithGuide();
        $saved = [];
        $textRepository = self::createStub(UsageGuideTextRepository::class);
        $textRepository->method('save')->willReturnCallback(static function (UsageGuideText $text) use (&$saved): void {
            $saved[] = [$text->guidePath, $text->content];
        });
        $extractor = $this->createMock(PdfTextExtractor::class);
        $extractor->expects($this->once())->method('extract')->with('%PDF')->willReturn('Hissez la voile.');

        $this->handle($equipment, 'guide.pdf', $textRepository, $extractor);

        self::assertSame([['guide.pdf', null], ['guide.pdf', 'Hissez la voile.']], $saved);
    }

    public function testItIgnoresAGuideThatWasReplaced(): void
    {
        $this->assertNothingIsExtracted(self::equipmentWithGuide(), 'old.pdf');
    }

    public function testItIgnoresAnEquipmentThatWasDeleted(): void
    {
        $this->assertNothingIsExtracted(null, 'guide.pdf');
    }

    public function testAMessageDeliveredAgainAfterACrashDoesNotStartTheExtractionAgain(): void
    {
        $equipment = self::equipmentWithGuide();

        $this->assertNothingIsExtracted($equipment, 'guide.pdf', new UsageGuideText($equipment));
    }

    private function assertNothingIsExtracted(?Equipment $equipment, string $guidePath, ?UsageGuideText $existing = null): void
    {
        $textRepository = $this->createMock(UsageGuideTextRepository::class);
        $textRepository->method('find')->willReturn($existing);
        $textRepository->expects($this->never())->method('save');
        $extractor = $this->createMock(PdfTextExtractor::class);
        $extractor->expects($this->never())->method('extract');

        $this->handle($equipment, $guidePath, $textRepository, $extractor);
    }

    private function handle(?Equipment $equipment, string $guidePath, UsageGuideTextRepository $textRepository, PdfTextExtractor $extractor): void
    {
        $target = $equipment ?? self::equipmentWithGuide();
        $message = new ExtractUsageGuideText((string) $target->association->id, (string) $target->id, $guidePath);
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        if (null === $equipment) {
            $equipmentRepository->method('get')->willThrowException(EquipmentException::notFound($target->association->id, $target->id));
        } else {
            $equipmentRepository->method('get')->willReturn($equipment);
        }
        $documentStorage = self::createStub(DocumentStorage::class);
        $documentStorage->method('read')->willReturnCallback(static function (): mixed {
            $stream = fopen('php://memory', 'r+');
            \assert(\is_resource($stream));
            fwrite($stream, '%PDF');
            rewind($stream);

            return $stream;
        });

        new ExtractUsageGuideTextHandler($equipmentRepository, $textRepository, $documentStorage, $extractor)($message);
    }

    private static function equipmentWithGuide(): Equipment
    {
        $equipment = self::individual();
        $equipment->attachUsageGuide('guide.pdf');

        return $equipment;
    }
}
