<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\DeleteEquipment;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DeleteEquipment::class)]
final class DeleteEquipmentTest extends EquipmentUseCaseTestCase
{
    public function testItRemovesTheEquipment(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('get')->with($item->association->id, $item->id)->willReturn($item);
        $equipmentRepository->expects($this->once())->method('remove')->with($item);

        new DeleteEquipment($equipmentRepository)($item->association->id, $item->id);
    }

    public function testItRemovesNothingWhenTheEquipmentIsNotFound(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->method('get')->willThrowException(EquipmentException::notFound($item->association->id, $item->id));
        $equipmentRepository->expects($this->never())->method('remove');

        $this->expectException(EquipmentException::class);

        new DeleteEquipment($equipmentRepository)($item->association->id, $item->id);
    }
}
