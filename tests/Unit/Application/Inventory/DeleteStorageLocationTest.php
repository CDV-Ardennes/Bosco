<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\DeleteStorageLocation;
use App\Domain\Exception\StorageLocationInUse;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\StorageLocation;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\StorageLocationRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DeleteStorageLocation::class)]
#[CoversClass(StorageLocationInUse::class)]
final class DeleteStorageLocationTest extends EquipmentUseCaseTestCase
{
    public function testItDeletesALocationThatNothingUses(): void
    {
        $location = new StorageLocation(self::category(ProcessingMode::Quantity)->association, 'Hangar');
        $repository = $this->createMock(StorageLocationRepository::class);
        $repository->expects($this->once())->method('get')->with($location->association->id, $location->id)->willReturn($location);
        $repository->expects($this->once())->method('remove')->with($location);

        new DeleteStorageLocation($repository, self::createStub(EquipmentRepository::class))($location->association->id, $location->id);
    }

    public function testItRefusesToDeleteALocationInUse(): void
    {
        $location = new StorageLocation(self::category(ProcessingMode::Quantity)->association, 'Hangar');
        $repository = $this->createMock(StorageLocationRepository::class);
        $repository->method('get')->willReturn($location);
        $repository->expects($this->never())->method('remove');
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('countItemsInStorageLocation')->willReturn(3);

        $this->expectExceptionObject(new StorageLocationInUse(3));

        new DeleteStorageLocation($repository, $equipmentRepository)($location->association->id, $location->id);
    }
}
