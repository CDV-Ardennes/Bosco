<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Exception\InventoryException;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\Inventory;
use App\Domain\Model\InventorySheetStatus;
use App\Domain\Model\InventoryStatus;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Infrastructure\Repository\DoctrineInventoryRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(DoctrineInventoryRepository::class)]
final class DoctrineInventoryRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private InventoryRepository $repository;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->repository = self::getContainer()->get(InventoryRepository::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }
        parent::tearDown();
    }

    public function testItRoundTripsASessionAndItsSheets(): void
    {
        // The columns store whole seconds.
        self::mockTime('2026-12-13 10:00:00');
        $equipment = $this->pooled('M1', 'M2');
        $user = $this->user($equipment);
        $inventory = Inventory::start($equipment, $user);
        [$m1] = $equipment->units();
        $sheet = $inventory->recordSheet($m1, null, EquipmentState::OutOfService, 'Torn strap.', $user);
        $inventory->attachPhoto($sheet->id, 'photo.jpg');
        $inventory->validateSheet($sheet->id, $user);
        $this->repository->save($inventory);
        $this->em->clear();

        $loaded = $this->repository->get(new AssociationId((string) $equipment->association->id), new InventoryId((string) $inventory->id));

        self::assertNotSame($inventory, $loaded);
        self::assertSame((string) $equipment->id, (string) $loaded->equipment->id);
        self::assertSame((string) $user->id, (string) $loaded->startedBy?->id);
        self::assertSame(InventoryStatus::InProgress, $loaded->status);
        self::assertEquals(new \DateTimeImmutable('2026-12-13 10:00:00'), $loaded->startedAt);
        $loadedSheet = $loaded->sheet($sheet->id);
        self::assertSame((string) $m1->id, (string) $loadedSheet->unit?->id);
        self::assertSame(InventorySheetStatus::Validated, $loadedSheet->status);
        self::assertSame(EquipmentState::OutOfService, $loadedSheet->state);
        self::assertSame('Torn strap.', $loadedSheet->comment);
        self::assertSame('photo.jpg', $loadedSheet->photoPath);
        self::assertEquals(new \DateTimeImmutable('2026-12-13 10:00:00'), $loadedSheet->validatedAt);
        self::assertSame(['M2'], array_map(static fn ($unit): string => $unit->label, $loaded->remainingUnits()));
    }

    public function testASessionOfAnotherAssociationIsNotFound(): void
    {
        $inventory = Inventory::start($this->pooled('M1'), null);
        $this->repository->save($inventory);

        $this->expectException(InventoryException::class);

        $this->repository->get(AssociationFactory::createOne()->id, $inventory->id);
    }

    public function testItFindsTheSessionInProgressAndListsTheSessionsTheMostRecentFirst(): void
    {
        $clock = self::mockTime('2026-12-13 10:00:00');
        $equipment = $this->pooled('M1');
        $first = Inventory::start($equipment, null);
        $first->close(null);
        $this->repository->save($first);
        $clock->sleep(3600);
        $second = Inventory::start($equipment, null);
        $this->repository->save($second);
        $this->repository->save(Inventory::start($this->pooled('M1'), null));
        $associationId = $equipment->association->id;

        self::assertSame($second, $this->repository->findInProgress($associationId, $equipment->id));
        self::assertNull($this->repository->findInProgress(AssociationFactory::createOne()->id, $equipment->id));
        self::assertSame([$second, $first], $this->repository->listByEquipment($associationId, $equipment->id));
    }

    public function testItListsTheSessionsInProgressOfTheAssociationTheOldestFirst(): void
    {
        $clock = self::mockTime('2026-12-13 10:00:00');
        $equipment = $this->pooled('M1', 'M2');
        $associationId = $equipment->association->id;
        $older = Inventory::start($equipment, null);
        [$m1] = $equipment->units();
        $older->recordSheet($m1, null, EquipmentState::InService, null, $this->user($equipment));
        $this->repository->save($older);
        $clock->sleep(3600);
        $other = EquipmentFactory::createOne(['category' => $equipment->category, 'unitLabels' => ['A1']]);
        $newer = Inventory::start($other, null);
        $this->repository->save($newer);
        $closed = Inventory::start(EquipmentFactory::createOne(['category' => $equipment->category, 'unitLabels' => ['B1']]), null);
        $closed->close(null);
        $this->repository->save($closed);
        $this->repository->save(Inventory::start($this->pooled('M1'), null));
        $this->em->clear();

        $sessions = $this->repository->listInProgressByAssociation($associationId);

        self::assertSame([(string) $older->id, (string) $newer->id], array_map(static fn (Inventory $inventory): string => (string) $inventory->id, $sessions));
        self::assertTrue($sessions[0]->hasDrafts());
        self::assertSame(['M2'], array_map(static fn ($unit): string => $unit->label, $sessions[0]->remainingUnits()));
    }

    public function testAnEquipmentHasOneSessionInProgressOnly(): void
    {
        $equipment = $this->pooled('M1');
        $this->repository->save(Inventory::start($equipment, null));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->repository->save(Inventory::start($equipment, null));
    }

    public function testRemovingAUnitDeletesItsSheets(): void
    {
        $equipment = $this->pooled('M1', 'M2');
        [$m1] = $equipment->units();
        $inventory = Inventory::start($equipment, null);
        $inventory->recordSheet($m1, null, EquipmentState::InService, null, $this->user($equipment));
        $this->repository->save($inventory);

        $equipment->removeUnit($m1->id);
        self::getContainer()->get(EquipmentRepository::class)->save($equipment);
        $this->em->clear();

        self::assertSame([], $this->repository->get($equipment->association->id, $inventory->id)->sheets());
    }

    public function testDeletingAnEquipmentDeletesItsSessions(): void
    {
        $equipment = $this->pooled('M1');
        $inventory = Inventory::start($equipment, null);
        $this->repository->save($inventory);

        self::getContainer()->get(EquipmentRepository::class)->remove($equipment);
        $this->em->clear();

        $this->expectException(InventoryException::class);

        $this->repository->get($equipment->association->id, $inventory->id);
    }

    private function pooled(string ...$labels): Equipment
    {
        $association = AssociationFactory::createOne();

        return EquipmentFactory::createOne([
            'category' => CategoryFactory::createOne(['association' => $association, 'processingMode' => ProcessingMode::Pooled]),
            'unitLabels' => $labels,
        ]);
    }

    private function user(Equipment $equipment): User
    {
        return UserFactory::createOne(['association' => $equipment->association]);
    }
}
