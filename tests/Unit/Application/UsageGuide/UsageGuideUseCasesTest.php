<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\UsageGuide;

use App\Application\UsageGuide\AttachUsageGuide;
use App\Application\UsageGuide\Message\ExtractUsageGuideText;
use App\Application\UsageGuide\RemoveUsageGuide;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\UsageGuideTextRepository;
use App\Domain\Service\DocumentStorage;
use App\Tests\Unit\Application\Inventory\InventoryUseCaseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(AttachUsageGuide::class)]
#[CoversClass(RemoveUsageGuide::class)]
final class UsageGuideUseCasesTest extends InventoryUseCaseTestCase
{
    public function testItStoresTheFirstGuideAndStartsTheExtractionOfItsText(): void
    {
        $equipment = self::individual();
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('get')->with($equipment->association->id, $equipment->id)->willReturn($equipment);
        $equipmentRepository->expects($this->once())->method('save')->with($equipment);
        $textRepository = $this->createMock(UsageGuideTextRepository::class);
        $textRepository->expects($this->never())->method('removeByGuidePath');
        $documentStorage = $this->createMock(DocumentStorage::class);
        $documentStorage->expects($this->once())->method('store')->with(self::stringStartsWith($equipment->usageGuideDirectory().'/'), '%PDF');
        $documentStorage->expects($this->never())->method('delete');
        $messages = [];

        new AttachUsageGuide($equipmentRepository, $textRepository, $documentStorage, self::transactionRunner(), self::bus($messages))($equipment->association->id, $equipment->id, '%PDF');

        self::assertNotNull($equipment->usageGuidePath);
        self::assertEquals([new ExtractUsageGuideText((string) $equipment->association->id, (string) $equipment->id, $equipment->usageGuidePath)], $messages);
    }

    public function testANewGuideDeletesTheFileAndTheTextOfTheReplacedOne(): void
    {
        $equipment = self::individual();
        $equipment->attachUsageGuide('old.pdf');
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($equipment);
        $textRepository = $this->createMock(UsageGuideTextRepository::class);
        $textRepository->expects($this->once())->method('removeByGuidePath')->with($equipment->association->id, 'old.pdf');
        $documentStorage = $this->createMock(DocumentStorage::class);
        $documentStorage->expects($this->once())->method('delete')->with('old.pdf');
        $messages = [];

        new AttachUsageGuide($equipmentRepository, $textRepository, $documentStorage, self::transactionRunner(), self::bus($messages))($equipment->association->id, $equipment->id, '%PDF');

        self::assertNotSame('old.pdf', $equipment->usageGuidePath);
    }

    public function testAFailedSaveDeletesTheNewFileAndKeepsTheOldOne(): void
    {
        $equipment = self::individual();
        $equipment->attachUsageGuide('old.pdf');
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($equipment);
        $equipmentRepository->method('save')->willThrowException(new \RuntimeException('The database is down.'));
        $stored = null;
        $documentStorage = $this->createMock(DocumentStorage::class);
        $documentStorage->method('store')->willReturnCallback(static function (string $path) use (&$stored): void {
            $stored = $path;
        });
        $documentStorage->expects($this->once())->method('delete')->willReturnCallback(static function (string $path) use (&$stored): void {
            self::assertSame($stored, $path);
        });
        $messages = [];

        try {
            new AttachUsageGuide($equipmentRepository, self::createStub(UsageGuideTextRepository::class), $documentStorage, self::transactionRunner(), self::bus($messages))($equipment->association->id, $equipment->id, '%PDF');
            self::fail('The failure must reach the caller.');
        } catch (\RuntimeException $e) {
            self::assertSame('The database is down.', $e->getMessage());
        }

        self::assertSame([], $messages);
    }

    public function testItRemovesTheGuideItsTextAndItsFile(): void
    {
        $equipment = self::individual();
        $equipment->attachUsageGuide('old.pdf');
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('get')->with($equipment->association->id, $equipment->id)->willReturn($equipment);
        $equipmentRepository->expects($this->once())->method('save')->with($equipment);
        $textRepository = $this->createMock(UsageGuideTextRepository::class);
        $textRepository->expects($this->once())->method('removeByGuidePath')->with($equipment->association->id, 'old.pdf');
        $documentStorage = $this->createMock(DocumentStorage::class);
        $documentStorage->expects($this->once())->method('delete')->with('old.pdf');

        new RemoveUsageGuide($equipmentRepository, $textRepository, $documentStorage, self::transactionRunner())($equipment->association->id, $equipment->id);

        self::assertNull($equipment->usageGuidePath);
    }

    public function testRemovingAGuideThatDoesNotExistDoesNothing(): void
    {
        $equipment = self::individual();
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($equipment);
        $equipmentRepository->expects($this->never())->method('save');
        $documentStorage = $this->createMock(DocumentStorage::class);
        $documentStorage->expects($this->never())->method('delete');

        new RemoveUsageGuide($equipmentRepository, self::createStub(UsageGuideTextRepository::class), $documentStorage, self::transactionRunner())($equipment->association->id, $equipment->id);
    }

    /**
     * @param list<object> $messages the dispatched messages
     */
    private static function bus(array &$messages): MessageBusInterface
    {
        $bus = self::createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static function (object $message) use (&$messages): Envelope {
            $messages[] = $message;

            return new Envelope($message);
        });

        return $bus;
    }
}
