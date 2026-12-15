<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\EquipmentImportRow;
use App\Application\Inventory\EquipmentImportUnit;
use App\Application\Inventory\ImportEquipment;
use App\Domain\Exception\CategoryException;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Category;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(ImportEquipment::class)]
final class ImportEquipmentTest extends InventoryUseCaseTestCase
{
    use ClockSensitiveTrait;

    public function testItSavesEveryRowInOneTransaction(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $pooled = self::category(ProcessingMode::Pooled);
        $quantity = self::category(ProcessingMode::Quantity);
        $individual = self::category(ProcessingMode::Individual);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->exactly(3))->method('save');
        $transactions = 0;

        $result = new ImportEquipment(self::categories($pooled, $quantity, $individual), $equipmentRepository, self::transactionRunner($transactions))(
            $pooled->association->id,
            [
                new EquipmentImportRow((string) $pooled->id, 'Gilets M', units: [new EquipmentImportUnit('M1'), new EquipmentImportUnit('M2')]),
                new EquipmentImportRow((string) $quantity->id, 'Verres', inventoryEntryDate: '2024-03-15', state: 'planned', quantity: 24),
                new EquipmentImportRow((string) $individual->id, 'Zodiac', serialNumber: 'ZX1', priceAtArrival: 150000, manufacturingYear: '2021', yearlyDecrease: '12.5', estimatedReplacementPrice: 180000),
            ],
        );

        self::assertTrue($result->saved);
        self::assertSame([], $result->errors);
        self::assertSame(1, $transactions);
        [$gilets, $verres, $zodiac] = $result->equipment;
        self::assertSame(['M1', 'M2'], array_map(static fn ($unit): string => $unit->label, $gilets->units()));
        self::assertSame(EquipmentState::InService, $gilets->units()[0]->state);
        self::assertSame(24, $verres->quantity);
        self::assertSame(EquipmentState::Planned, $verres->state);
        self::assertEquals(new \DateTimeImmutable('2024-03-15'), $verres->inventoryEntryDate);
        self::assertSame('ZX1', $zodiac->serialNumber);
        self::assertSame('2021', $zodiac->manufacturingYear?->value);
        self::assertSame(150000, $zodiac->priceAtArrival);
        self::assertSame('12.50', $zodiac->yearlyDecrease?->value);
        self::assertSame(180000, $zodiac->estimatedReplacementPrice);
        self::assertEquals(new \DateTimeImmutable('2026-12-14'), $zodiac->inventoryEntryDate);
    }

    public function testTheRowsAndTheUnitsStartInAnyInitialState(): void
    {
        $pooled = self::category(ProcessingMode::Pooled);
        $individual = self::category(ProcessingMode::Individual);

        $result = new ImportEquipment(self::categories($pooled, $individual), self::createStub(EquipmentRepository::class), self::transactionRunner())(
            $pooled->association->id,
            [
                new EquipmentImportRow((string) $pooled->id, 'Combinaisons shorty Tribord noir/rouge', notes: 'Shorty, noir/rouge', units: [
                    new EquipmentImportUnit('XS1', notes: 'Taille XS. BON'),
                    new EquipmentImportUnit('XS2', state: 'missing', notes: 'MANQUANT 2021', priceAtArrival: 4_000),
                    new EquipmentImportUnit('XS3', state: 'out_of_service', statusComment: 'Grignotée au torse.'),
                ]),
                new EquipmentImportRow((string) $pooled->id, 'Combinaisons perdues', state: 'missing', units: [new EquipmentImportUnit('M1')]),
                new EquipmentImportRow((string) $pooled->id, 'Combinaisons HS', state: 'out_of_service', statusComment: 'Néoprène déchiré.', units: [new EquipmentImportUnit('L1')]),
                new EquipmentImportRow((string) $individual->id, 'Compresseur', state: 'out_of_service', statusComment: 'Moteur grillé.'),
            ],
        );

        self::assertSame([], $result->errors);
        [$shorties, $lost, $broken, $compressor] = $result->equipment;
        self::assertSame(
            [['XS1', EquipmentState::InService, 'Taille XS. BON', null, null], ['XS2', EquipmentState::Missing, 'MANQUANT 2021', 4_000, null], ['XS3', EquipmentState::OutOfService, null, null, 'Grignotée au torse.']],
            array_map(static fn ($unit): array => [$unit->label, $unit->state, $unit->notes, $unit->priceAtArrival, $unit->statusComment], $shorties->units()),
        );
        self::assertSame(EquipmentState::Missing, $lost->units()[0]->state, 'A unit with no state takes the state of its row.');
        self::assertSame([EquipmentState::OutOfService, 'Néoprène déchiré.'], [$broken->units()[0]->state, $broken->units()[0]->statusComment]);
        self::assertSame([EquipmentState::OutOfService, 'Moteur grillé.'], [$compressor->state, $compressor->statusComment]);
    }

    public function testARowWithAnErrorSavesNothingAndReportsEachError(): void
    {
        $pooled = self::category(ProcessingMode::Pooled);
        $quantity = self::category(ProcessingMode::Quantity);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->never())->method('save');

        $result = new ImportEquipment(self::categories($pooled, $quantity), $equipmentRepository, self::transactionRunner())(
            $pooled->association->id,
            [
                new EquipmentImportRow((string) $pooled->id, 'Gilets M', units: [new EquipmentImportUnit('M1'), new EquipmentImportUnit('m1')]),
                new EquipmentImportRow((string) $quantity->id, 'Verres'),
                new EquipmentImportRow((string) $quantity->id, 'Assiettes', quantity: 12),
                new EquipmentImportRow((string) CategoryId::create(), 'Inconnu'),
                new EquipmentImportRow('not-a-uuid', 'Inconnu'),
                new EquipmentImportRow((string) $quantity->id, 'Tasses', inventoryEntryDate: '15/03/2024', quantity: 6),
                new EquipmentImportRow((string) $quantity->id, 'Bols', state: 'broken', quantity: 6),
                new EquipmentImportRow((string) $quantity->id, '   ', quantity: 6),
                new EquipmentImportRow((string) $quantity->id, 'Pichets', quantity: 6, yearlyDecrease: '101'),
                new EquipmentImportRow((string) $quantity->id, 'Carafes', state: 'in_maintenance', quantity: 6),
                new EquipmentImportRow((string) $quantity->id, 'Plateaux', state: 'missing', statusComment: 'Perdus.', quantity: 6),
                new EquipmentImportRow((string) $pooled->id, 'Gilets L', units: [new EquipmentImportUnit('L1', state: 'decommissioned')]),
            ],
        );

        self::assertFalse($result->saved);
        self::assertCount(1, $result->equipment);
        self::assertSame([0, 1, 3, 4, 5, 6, 7, 8, 9, 10, 11], array_keys($result->errors));
        self::assertSame(EquipmentException::duplicateUnitLabel()->getMessage(), $result->errors[0]);
    }

    public function testUnitsNeedAPooledCategory(): void
    {
        $quantity = self::category(ProcessingMode::Quantity);

        $result = new ImportEquipment(self::categories($quantity), self::createStub(EquipmentRepository::class), self::transactionRunner())(
            $quantity->association->id,
            [new EquipmentImportRow((string) $quantity->id, 'Verres', quantity: 24, units: [new EquipmentImportUnit('V1')])],
        );

        self::assertArrayHasKey(0, $result->errors);
    }

    public function testItRefusesAnEmptyImport(): void
    {
        $this->expectException(EquipmentException::class);

        new ImportEquipment(self::createStub(CategoryRepository::class), self::createStub(EquipmentRepository::class), self::transactionRunner())(
            self::category(ProcessingMode::Quantity)->association->id,
            [],
        );
    }

    public function testItRefusesMoreRowsThanTheLimit(): void
    {
        $quantity = self::category(ProcessingMode::Quantity);

        $this->expectExceptionObject(EquipmentException::invalidImportSize(ImportEquipment::MAX_ROWS));

        new ImportEquipment(self::categories($quantity), self::createStub(EquipmentRepository::class), self::transactionRunner())(
            $quantity->association->id,
            array_fill(0, ImportEquipment::MAX_ROWS + 1, new EquipmentImportRow((string) $quantity->id, 'Verres', quantity: 1)),
        );
    }

    /**
     * A category repository that knows the given categories, and nothing else.
     */
    private static function categories(Category ...$categories): CategoryRepository
    {
        $repository = self::createStub(CategoryRepository::class);
        $repository->method('get')->willReturnCallback(static function (AssociationId $associationId, CategoryId $id) use ($categories): Category {
            foreach ($categories as $category) {
                if ((string) $category->id === (string) $id) {
                    return $category;
                }
            }

            throw CategoryException::notFound($associationId, $id);
        });

        return $repository;
    }
}
