<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\DeleteEquipment;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Service\DocumentStorage;
use App\Domain\Service\PhotoStorage;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DeleteEquipment::class)]
final class DeleteEquipmentTest extends EquipmentUseCaseTestCase
{
    public function testItRemovesTheEquipmentThePhotosOfItsInventoriesAndItsUsageGuide(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('get')->with($item->association->id, $item->id)->willReturn($item);
        $equipmentRepository->expects($this->once())->method('remove')->with($item);
        $photoStorage = $this->createMock(PhotoStorage::class);
        $photoStorage->expects($this->once())->method('deleteDirectory')->with($item->association->id.'/'.$item->id);
        $documentStorage = $this->createMock(DocumentStorage::class);
        $documentStorage->expects($this->once())->method('deleteDirectory')->with($item->association->id.'/'.$item->id);

        new DeleteEquipment($equipmentRepository, $photoStorage, $documentStorage)($item->association->id, $item->id);
    }

    public function testItRemovesNothingWhenTheEquipmentIsNotFound(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->method('get')->willThrowException(EquipmentException::notFound($item->association->id, $item->id));
        $equipmentRepository->expects($this->never())->method('remove');
        $photoStorage = $this->createMock(PhotoStorage::class);
        $photoStorage->expects($this->never())->method('deleteDirectory');
        $documentStorage = $this->createMock(DocumentStorage::class);
        $documentStorage->expects($this->never())->method('deleteDirectory');

        $this->expectException(EquipmentException::class);

        new DeleteEquipment($equipmentRepository, $photoStorage, $documentStorage)($item->association->id, $item->id);
    }
}
