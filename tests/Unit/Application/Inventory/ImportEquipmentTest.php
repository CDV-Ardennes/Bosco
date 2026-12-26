<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\EquipmentImportRow;
use App\Application\Inventory\EquipmentImportUnit;
use App\Application\Inventory\ImportedValueInNotes;
use App\Application\Inventory\ImportEquipment;
use App\Domain\Exception\CategoryException;
use App\Domain\Exception\EquipmentException;
use App\Domain\Exception\StorageLocationException;
use App\Domain\Model\AttributeType;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\StorageLocation;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\StorageLocationRepository;
use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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

        $result = new ImportEquipment(self::categories($pooled, $quantity, $individual), $equipmentRepository, self::locations(), self::transactionRunner($transactions))(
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
        self::assertCount(2, array_unique(array_map(static fn ($unit): string => $unit->shortCode->value, $gilets->units())), 'Each unit gets a short code.');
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

        $result = new ImportEquipment(self::categories($pooled, $individual), self::createStub(EquipmentRepository::class), self::locations(), self::transactionRunner())(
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

        $result = new ImportEquipment(self::categories($pooled, $quantity), $equipmentRepository, self::locations(), self::transactionRunner())(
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

    public function testADateThatDoesNotExistIsARowError(): void
    {
        $quantity = self::category(ProcessingMode::Quantity);

        $result = new ImportEquipment(self::categories($quantity), self::createStub(EquipmentRepository::class), self::locations(), self::transactionRunner())(
            $quantity->association->id,
            [new EquipmentImportRow((string) $quantity->id, 'Tasses', inventoryEntryDate: '2025-02-31', quantity: 6)],
        );

        self::assertFalse($result->saved);
        self::assertSame([0], array_keys($result->errors));
    }

    public function testUnitsNeedAPooledCategory(): void
    {
        $quantity = self::category(ProcessingMode::Quantity);

        $result = new ImportEquipment(self::categories($quantity), self::createStub(EquipmentRepository::class), self::locations(), self::transactionRunner())(
            $quantity->association->id,
            [new EquipmentImportRow((string) $quantity->id, 'Verres', quantity: 24, units: [new EquipmentImportUnit('V1')])],
        );

        self::assertArrayHasKey(0, $result->errors);
    }

    public function testTheValuesOfTheIndividualAndQuantityModesGoToTheEquipment(): void
    {
        $individual = self::category(ProcessingMode::Individual);
        $individual->defineAttributes([$brand = AttributeDefinition::create('Marque', AttributeType::Text), $power = AttributeDefinition::create('Puissance', AttributeType::Number)]);
        $quantity = self::category(ProcessingMode::Quantity);
        $quantity->defineAttributes([$colour = AttributeDefinition::create('Couleur', AttributeType::Text)]);

        $result = new ImportEquipment(self::categories($individual, $quantity), self::createStub(EquipmentRepository::class), self::locations(), self::transactionRunner())(
            $individual->association->id,
            [
                new EquipmentImportRow((string) $individual->id, 'Zodiac', attributes: ['marque' => 'Newmatic', 'Puissance' => '25,5']),
                new EquipmentImportRow((string) $quantity->id, 'Verres', quantity: 24, attributes: [' Couleur ' => 'Transparent']),
            ],
        );

        self::assertTrue($result->saved);
        [$zodiac, $glasses] = $result->equipment;
        self::assertSame(['Newmatic', 25.5], [$zodiac->attributeValues->get((string) $brand->id), $zodiac->attributeValues->get((string) $power->id)]);
        self::assertSame('Transparent', $glasses->attributeValues->get((string) $colour->id));
        self::assertSame([], $result->valuesInNotes);
    }

    public function testAValueThatEveryUnitHasGoesToTheEquipment(): void
    {
        $pooled = self::category(ProcessingMode::Pooled);
        $pooled->defineAttributes([$colour = AttributeDefinition::create('Couleur', AttributeType::Text), $size = AttributeDefinition::create('Taille', AttributeType::Text), $length = AttributeDefinition::create('Longueur', AttributeType::Number)]);

        $result = new ImportEquipment(self::categories($pooled), self::createStub(EquipmentRepository::class), self::locations(), self::transactionRunner())(
            $pooled->association->id,
            [
                new EquipmentImportRow((string) $pooled->id, 'Shorty Tribord', units: [
                    new EquipmentImportUnit('XS1', attributes: ['Couleur' => 'noir/rouge', 'Taille' => 'XS', 'Longueur' => '1,5']),
                    new EquipmentImportUnit('S1', attributes: ['Couleur' => 'noir/rouge', 'Taille' => 'S', 'Longueur' => '1.5']),
                ]),
                new EquipmentImportRow((string) $pooled->id, 'Shorty Boreal', attributes: ['Couleur' => 'bleu'], units: [
                    new EquipmentImportUnit('B1', attributes: ['Couleur' => 'rouge']),
                    new EquipmentImportUnit('B2', attributes: ['Couleur' => 'rouge']),
                ]),
                new EquipmentImportRow((string) $pooled->id, 'Shorty Decathlon', attributes: ['Couleur' => 'vert'], units: [
                    new EquipmentImportUnit('D1', attributes: ['Couleur' => 'vert']),
                    new EquipmentImportUnit('D2', attributes: ['Couleur' => 'vert']),
                    new EquipmentImportUnit('D3'),
                ]),
            ],
        );

        self::assertTrue($result->saved);
        [$tribord, $boreal, $decathlon] = $result->equipment;
        self::assertSame(['noir/rouge', 1.5], [$tribord->attributeValues->get((string) $colour->id), $tribord->attributeValues->get((string) $length->id)], 'Values that are equal once read, such as 1,5 and 1.5, are shared.');
        self::assertNull($tribord->attributeValues->get((string) $size->id));
        self::assertSame(
            [['S', null, null], ['XS', null, null]],
            array_map(static fn ($unit): array => [$unit->attributeValues->get((string) $size->id), $unit->attributeValues->get((string) $colour->id), $unit->attributeValues->get((string) $length->id)], $tribord->units()),
            'A value that differs on one unit stays on each unit.',
        );
        self::assertSame('bleu', $boreal->attributeValues->get((string) $colour->id));
        self::assertSame(['rouge', 'rouge'], array_map(static fn ($unit) => $unit->attributeValues->get((string) $colour->id), $boreal->units()), 'A value shared by the units stays on them when the row gives another one.');
        self::assertSame('vert', $decathlon->attributeValues->get((string) $colour->id));
        self::assertSame(['vert', 'vert', null], array_map(static fn ($unit) => $unit->attributeValues->get((string) $colour->id), $decathlon->units()), 'A value that a unit lacks is not shared.');
    }

    public function testAValueOfTheWrongTypeGoesToTheNotes(): void
    {
        $pooled = self::category(ProcessingMode::Pooled);
        $pooled->defineAttributes([$length = AttributeDefinition::create('Longueur', AttributeType::Number), $checked = AttributeDefinition::create('Vérifiée le', AttributeType::Date)]);

        $result = new ImportEquipment(self::categories($pooled), self::createStub(EquipmentRepository::class), self::locations(), self::transactionRunner())(
            $pooled->association->id,
            [
                new EquipmentImportRow((string) $pooled->id, 'Gilets', units: [new EquipmentImportUnit('M1', attributes: ['Longueur' => '1,2'])]),
                new EquipmentImportRow((string) $pooled->id, 'Combinaisons', notes: 'Stock du club', attributes: ['Longueur' => 'environ 2 m', 'Vérifiée le' => '2025'], units: [
                    new EquipmentImportUnit('XS1', notes: 'BON', attributes: ['Vérifiée le' => '15/03/2025']),
                    new EquipmentImportUnit('XS2', attributes: ['Vérifiée le' => 'mars 2025', 'Longueur' => 'true']),
                ]),
            ],
        );

        self::assertTrue($result->saved);
        $wetsuits = $result->equipment[1];
        self::assertSame("Stock du club\nLongueur : environ 2 m\nVérifiée le : 2025", $wetsuits->notes);
        self::assertNull($wetsuits->attributeValues->get((string) $length->id));
        [$xs1, $xs2] = $wetsuits->units();
        self::assertSame(['BON', '2025-03-15'], [$xs1->notes, $xs1->attributeValues->get((string) $checked->id)]);
        self::assertSame("Vérifiée le : mars 2025\nLongueur : true", $xs2->notes);
        self::assertEquals(
            [1 => [
                new ImportedValueInNotes('Longueur', 'environ 2 m'),
                new ImportedValueInNotes('Vérifiée le', '2025'),
                new ImportedValueInNotes('Vérifiée le', 'mars 2025', 'XS2'),
                new ImportedValueInNotes('Longueur', 'true', 'XS2'),
            ]],
            $result->valuesInNotes,
        );
    }

    public function testAnUnknownAttributeNameIsARowError(): void
    {
        $pooled = self::category(ProcessingMode::Pooled);
        $pooled->defineAttributes([AttributeDefinition::create('Couleur', AttributeType::Text)]);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->never())->method('save');

        $result = new ImportEquipment(self::categories($pooled), $equipmentRepository, self::locations(), self::transactionRunner())(
            $pooled->association->id,
            [
                new EquipmentImportRow((string) $pooled->id, 'Gilets', attributes: ['Couleur' => 'rouge']),
                new EquipmentImportRow((string) $pooled->id, 'Combinaisons', units: [new EquipmentImportUnit('XS1', attributes: ['Taille' => 'XS'])]),
            ],
        );

        self::assertFalse($result->saved);
        self::assertSame([1 => CategoryException::attributeNotFound('Taille', ['Couleur'])->getMessage()], $result->errors);
    }

    public function testItFindsALocationInAnotherCaseAndCreatesAMissingOneOnce(): void
    {
        $quantity = self::category(ProcessingMode::Quantity);
        $shed = new StorageLocation($quantity->association, 'Hangar');
        $saved = [];

        $result = new ImportEquipment(self::categories($quantity), self::createStub(EquipmentRepository::class), self::locations([$shed], $saved), self::transactionRunner())(
            $quantity->association->id,
            [
                new EquipmentImportRow((string) $quantity->id, 'Plots', quantity: 1, location: ' hANGAR ', locationDetail: ' Rack 01 '),
                new EquipmentImportRow((string) $quantity->id, 'Bouées', quantity: 1, location: 'Remorque'),
                new EquipmentImportRow((string) $quantity->id, 'Ancres', quantity: 1, location: 'REMORQUE'),
                new EquipmentImportRow((string) $quantity->id, 'Verres', quantity: 1, location: '  '),
            ],
        );

        self::assertTrue($result->saved);
        self::assertSame(['Remorque'], array_map(static fn (StorageLocation $location): string => $location->name, $result->createdLocations));
        self::assertSame($result->createdLocations, $saved);
        self::assertSame(
            [['Hangar', 'Rack 01'], ['Remorque', null], ['Remorque', null], [null, null]],
            array_map(static fn (Equipment $equipment): array => [$equipment->storageLocation?->name, $equipment->locationDetail], $result->equipment),
        );
        self::assertSame($shed, $result->equipment[0]->storageLocation);
        self::assertSame($result->equipment[1]->storageLocation, $result->equipment[2]->storageLocation);
    }

    public function testAnImportWithAnErrorCreatesNoLocation(): void
    {
        $quantity = self::category(ProcessingMode::Quantity);
        $saved = [];

        $result = new ImportEquipment(self::categories($quantity), self::createStub(EquipmentRepository::class), self::locations([], $saved), self::transactionRunner())(
            $quantity->association->id,
            [
                new EquipmentImportRow((string) $quantity->id, 'Plots', quantity: 1, location: 'Hangar'),
                new EquipmentImportRow((string) $quantity->id, 'Bouées', quantity: 1, location: str_repeat('a', StorageLocation::NAME_MAX_LENGTH + 1)),
            ],
        );

        self::assertFalse($result->saved);
        self::assertSame([1 => StorageLocationException::nameTooLong(StorageLocation::NAME_MAX_LENGTH)->getMessage()], $result->errors);
        self::assertSame([[], []], [$result->createdLocations, $saved]);
    }

    /**
     * @param array{?string, ?string}       $row           the location and the detail of the row
     * @param list<array{?string, ?string}> $units         the location and the detail of each unit
     * @param array{?string, ?string}       $expectedRow
     * @param list<array{?string, ?string}> $expectedUnits the own location and detail of each unit
     */
    #[DataProvider('unitPlaces')]
    public function testALocationThatEveryUnitHasGoesToTheEquipment(array $row, array $units, array $expectedRow, array $expectedUnits): void
    {
        $pooled = self::category(ProcessingMode::Pooled);
        $importUnits = [];
        foreach ($units as $index => [$location, $detail]) {
            $importUnits[] = new EquipmentImportUnit('M'.$index, location: $location, locationDetail: $detail);
        }

        $result = new ImportEquipment(self::categories($pooled), self::createStub(EquipmentRepository::class), self::locations(), self::transactionRunner())(
            $pooled->association->id,
            [new EquipmentImportRow((string) $pooled->id, 'Gilets', units: $importUnits, location: $row[0], locationDetail: $row[1])],
        );

        $equipment = $result->equipment[0];
        self::assertSame($expectedRow, [$equipment->storageLocation?->name, $equipment->locationDetail]);
        self::assertSame($expectedUnits, array_map(static fn (EquipmentUnit $unit): array => [$unit->storageLocation?->name, $unit->locationDetail], $equipment->units()));
    }

    /**
     * @return iterable<string, array{array{?string, ?string}, list<array{?string, ?string}>, array{?string, ?string}, list<array{?string, ?string}>}>
     */
    public static function unitPlaces(): iterable
    {
        yield 'a shared location' => [[null, null], [['Hangar', 'Rack 01'], ['hangar', 'Rack 02']], ['Hangar', null], [[null, 'Rack 01'], [null, 'Rack 02']]];
        yield 'a shared location and detail' => [[null, null], [['Hangar', 'Rack 01'], ['Hangar', 'Rack 01']], ['Hangar', 'Rack 01'], [[null, null], [null, null]]];
        yield 'the location of the row' => [['Hangar', null], [['Hangar', null], ['Hangar', null]], ['Hangar', null], [[null, null], [null, null]]];
        yield 'another location on the row' => [['Voilerie', null], [['Hangar', null], ['Hangar', null]], ['Voilerie', null], [['Hangar', null], ['Hangar', null]]];
        yield 'a detail of the row that the units don\'t have' => [['Hangar', 'Rack 01'], [['Hangar', null], ['Hangar', null]], ['Hangar', 'Rack 01'], [['Hangar', null], ['Hangar', null]]];
        yield 'two locations' => [[null, null], [['Hangar', 'Rack 01'], ['Remorque', 'Rack 01']], [null, null], [['Hangar', 'Rack 01'], ['Remorque', 'Rack 01']]];
        yield 'a unit with no location' => [['Voilerie', null], [['Hangar', null], [null, null]], ['Voilerie', null], [['Hangar', null], [null, null]]];
    }

    public function testItRefusesAnEmptyImport(): void
    {
        $this->expectException(EquipmentException::class);

        new ImportEquipment(self::createStub(CategoryRepository::class), self::createStub(EquipmentRepository::class), self::locations(), self::transactionRunner())(
            self::category(ProcessingMode::Quantity)->association->id,
            [],
        );
    }

    public function testItRefusesMoreRowsThanTheLimit(): void
    {
        $quantity = self::category(ProcessingMode::Quantity);

        $this->expectExceptionObject(EquipmentException::invalidImportSize(ImportEquipment::MAX_ROWS));

        new ImportEquipment(self::categories($quantity), self::createStub(EquipmentRepository::class), self::locations(), self::transactionRunner())(
            $quantity->association->id,
            array_fill(0, ImportEquipment::MAX_ROWS + 1, new EquipmentImportRow((string) $quantity->id, 'Verres', quantity: 1)),
        );
    }

    /**
     * @param list<StorageLocation> $locations
     * @param list<StorageLocation> $saved     receives the saved locations
     */
    private static function locations(array $locations = [], array &$saved = []): StorageLocationRepository
    {
        $repository = self::createStub(StorageLocationRepository::class);
        $repository->method('listByAssociation')->willReturn($locations);
        $repository->method('save')->willReturnCallback(static function (StorageLocation $location) use (&$saved): void {
            $saved[] = $location;
        });

        return $repository;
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
