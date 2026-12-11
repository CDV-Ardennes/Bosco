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
        $repository = $this->createMock(EquipmentRepository::class);
        $repository->expects($this->once())->method('get')->with($item->associationId, $item->id)->willReturn($item);
        $repository->expects($this->once())->method('remove')->with($item);

        new DeleteEquipment($repository)($item->associationId, $item->id);
    }

    public function testItRemovesNothingWhenTheEquipmentIsNotFound(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $repository = $this->createMock(EquipmentRepository::class);
        $repository->method('get')->willThrowException(EquipmentException::notFound($item->associationId, $item->id));
        $repository->expects($this->never())->method('remove');

        $this->expectException(EquipmentException::class);

        new DeleteEquipment($repository)($item->associationId, $item->id);
    }
}
