<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Doctrine;

use App\Domain\Event\AssociationDeleted;
use App\Domain\Event\EquipmentUnitCreated;
use App\Domain\Event\InventoryCreated;
use App\Domain\Event\InventorySheetCreated;
use App\Domain\Event\InventorySheetDeleted;
use App\Domain\Event\LifecycleEvent;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\DefectReport;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\Inventory;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Model\PersonalAccessToken;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\StorageLocation;
use App\Domain\Model\User;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\Repository\PersonalAccessTokenRepository;
use App\Domain\Repository\StorageLocationRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Performer;
use App\Domain\ValueObject\Reporter;
use App\Domain\ValueObject\Rna;
use App\Infrastructure\Doctrine\LifecycleEventListener;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

#[CoversClass(LifecycleEventListener::class)]
final class LifecycleEventListenerTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private EntityManagerInterface $em;
    private AssociationRepository $associationRepository;
    private CategoryRepository $categoryRepository;
    private EquipmentRepository $equipmentRepository;
    private UserRepository $userRepository;
    private SlugGenerator $slugGenerator;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->associationRepository = self::getContainer()->get(AssociationRepository::class);
        $this->categoryRepository = self::getContainer()->get(CategoryRepository::class);
        $this->equipmentRepository = self::getContainer()->get(EquipmentRepository::class);
        $this->userRepository = self::getContainer()->get(UserRepository::class);
        $this->slugGenerator = self::getContainer()->get(SlugGenerator::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testACreationWritesTheValuesWithoutActorOutsideARequest(): void
    {
        self::mockTime('2026-12-13 10:00:00');
        $association = $this->association();
        $category = new Category($association, 'Bateaux', ProcessingMode::Individual);

        $entries = $this->newEntries(fn () => $this->categoryRepository->save($category));

        self::assertSame([[
            'action' => 'category.created',
            'target_type' => 'category',
            'target_id' => (string) $category->id,
            'changes' => '{"name": "Bateaux", "attributes": [], "description": null, "association_id": "'.$association->id.'", "processing_mode": "individual"}',
            'occurred_at' => '2026-12-13 10:00:00',
            'association_id' => (string) $association->id,
            'actor_id' => null,
            'impersonator_id' => null,
        ]], $entries);
    }

    public function testTheEntryReferencesTheLoggedInUser(): void
    {
        $association = $this->association();
        $user = User::forAssociation($association, new Email('john@example.com'), 'John', 'Doe');
        $this->userRepository->save($user);
        $this->logIn($user);

        $entries = $this->newEntries(fn () => $this->categoryRepository->save(new Category($association, 'Bateaux', ProcessingMode::Individual)));

        self::assertSame([(string) $user->id], array_column($entries, 'actor_id'));
    }

    public function testTheEntryReferencesTheSuperAdminWhoImpersonatesTheUser(): void
    {
        $association = $this->association();
        $user = User::forAssociation($association, new Email('john@example.com'), 'John', 'Doe');
        $this->userRepository->save($user);
        $superAdmin = User::superAdmin(new Email('ada@example.com'));
        $this->userRepository->save($superAdmin);
        self::getContainer()->get(TokenStorageInterface::class)->setToken(new SwitchUserToken($user, 'main', $user->getRoles(), new UsernamePasswordToken($superAdmin, 'main', $superAdmin->getRoles())));

        $entries = $this->newEntries(fn () => $this->categoryRepository->save(new Category($association, 'Bateaux', ProcessingMode::Individual)));

        self::assertSame([(string) $user->id], array_column($entries, 'actor_id'));
        self::assertSame([(string) $superAdmin->id], array_column($entries, 'impersonator_id'));
    }

    public function testAChangeWritesTheOldAndNewValuesOfTheChangedColumns(): void
    {
        $category = $this->category($this->association(), ProcessingMode::Individual);

        $entries = $this->newEntries(function () use ($category): void {
            $category->rename('Voiliers');
            $category->describe('Dériveurs');
            $this->categoryRepository->save($category);
        });

        self::assertSame(
            [['category.changed', '{"name": ["Catégorie", "Voiliers"], "description": [null, "Dériveurs"]}']],
            array_map(static fn (array $entry): array => [$entry['action'], $entry['changes']], $entries),
        );
    }

    public function testAChangeOfTheTimestampOrOfTheLastLoginOnlyWritesNothing(): void
    {
        $category = $this->category($this->association(), ProcessingMode::Individual);
        $user = User::forAssociation($category->association, new Email('john@example.com'), 'John', 'Doe');
        $this->userRepository->save($user);
        $clock = self::mockTime();
        $clock->sleep(60);

        $entries = $this->newEntries(function () use ($category, $user): void {
            $category->rename('Catégorie');
            $user->recordLogin('John', 'Doe', new \DateTimeImmutable());
            $this->em->flush();
        });

        self::assertSame([], $entries);
    }

    public function testAPersonalAccessTokenIsFollowedWithoutItsHashOrItsUses(): void
    {
        $user = User::forAssociation($this->association(), new Email('john@example.com'), 'John', 'Doe');
        $this->userRepository->save($user);
        $repository = self::getContainer()->get(PersonalAccessTokenRepository::class);
        $token = PersonalAccessToken::issue($user, 'Chatbot', PersonalAccessToken::hash('secret'), null);

        $entries = $this->newEntries(function () use ($repository, $token): void {
            $repository->save($token);
            $repository->markUsed($token->id, new \DateTimeImmutable());
        });

        self::assertCount(1, $entries);
        self::assertSame('personal_access_token.created', $entries[0]['action']);
        $changes = $entries[0]['changes'];
        self::assertIsString($changes);
        self::assertStringNotContainsString('token_hash', $changes);
        self::assertStringNotContainsString(PersonalAccessToken::hash('secret'), $changes);
    }

    public function testAStorageLocationAndAMoveOfAnEquipmentAreLogged(): void
    {
        $association = $this->association();
        $equipment = Equipment::pooled($this->category($association, ProcessingMode::Pooled), new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15')));
        $this->equipmentRepository->save($equipment);
        $repository = self::getContainer()->get(StorageLocationRepository::class);
        $location = new StorageLocation($association, 'Hangar');

        $entries = $this->newEntries(function () use ($repository, $location, $equipment): void {
            $repository->save($location);
            $location->rename('Voilerie');
            $repository->save($location);
            $equipment->describe(new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15'), storageLocation: $location));
            $this->equipmentRepository->save($equipment);
            $equipment->describe(new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15')));
            $this->equipmentRepository->save($equipment);
            $repository->remove($location);
        });

        self::assertSame(
            [
                ['storage_location.created', '{"name": "Hangar", "association_id": "'.$association->id.'"}'],
                ['storage_location.changed', '{"name": ["Hangar", "Voilerie"]}'],
                ['equipment.changed', '{"storage_location_id": [null, "'.$location->id.'"]}'],
                ['equipment.changed', '{"storage_location_id": ["'.$location->id.'", null]}'],
                ['storage_location.deleted', '{"label": "Voilerie"}'],
            ],
            array_map(static fn (array $entry): array => [$entry['action'], $entry['changes']], $entries),
        );
    }

    public function testTheUnitsOfAnEquipmentHaveTheirOwnLifecycle(): void
    {
        $association = $this->association();
        $equipment = Equipment::pooled($this->category($association, ProcessingMode::Pooled), new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15')));
        $this->equipmentRepository->save($equipment);
        $stateMachine = new StateMachine();
        $shortCode = '';

        $entries = $this->newEntries(function () use ($equipment, $stateMachine, &$shortCode): void {
            $unit = $equipment->addUnit('M1', EquipmentState::InService);
            $shortCode = $unit->shortCode->value;
            $this->equipmentRepository->save($equipment);
            $equipment->applyUnitTransition($stateMachine, $unit->id, EquipmentState::PUT_OUT_OF_SERVICE);
            $this->equipmentRepository->save($equipment);
            $equipment->removeUnit($unit->id);
            $this->equipmentRepository->save($equipment);
        });

        self::assertSame(
            [
                ['equipment_unit.created', '{"label": "M1", "notes": null, "state": "in_service", "short_code": "'.$shortCode.'", "equipment_id": "'.$equipment->id.'", "status_comment": null, "location_detail": null, "attribute_values": [], "price_at_arrival": null, "storage_location_id": null}'],
                ['equipment_unit.changed', '{"state": ["in_service", "out_of_service"]}'],
                ['equipment_unit.deleted', '{"label": "M1"}'],
            ],
            array_map(static fn (array $entry): array => [$entry['action'], $entry['changes']], $entries),
        );
        self::assertSame(array_fill(0, 3, (string) $association->id), array_column($entries, 'association_id'));
    }

    public function testAChangeOfStateIsAChangeOfTheEquipment(): void
    {
        $equipment = Equipment::individual(
            $this->category($this->association(), ProcessingMode::Individual),
            new EquipmentDetails('Minibus', new \DateTimeImmutable('2024-03-15')),
            null,
            EquipmentState::Planned,
        );
        $this->equipmentRepository->save($equipment);

        $entries = $this->newEntries(function () use ($equipment): void {
            $equipment->applyTransition(new StateMachine(), EquipmentState::COMMISSION);
            $this->equipmentRepository->save($equipment);
        });

        self::assertSame(
            [['equipment.changed', '{"state": ["planned", "in_service"]}']],
            array_map(static fn (array $entry): array => [$entry['action'], $entry['changes']], $entries),
        );
    }

    public function testTheInventorySessionsAndTheirSheetsHaveTheirOwnLifecycle(): void
    {
        self::mockTime('2026-12-13 10:00:00');
        $association = $this->association();
        $equipment = Equipment::pooled($this->category($association, ProcessingMode::Pooled), new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15')));
        $unit = $equipment->addUnit('M1', EquipmentState::InService);
        $this->equipmentRepository->save($equipment);
        $user = User::forAssociation($association, new Email('john@example.com'), 'John', 'Doe');
        $this->userRepository->save($user);
        $inventoryRepository = self::getContainer()->get(InventoryRepository::class);
        $inventory = Inventory::start($equipment, $user);

        $entries = $this->newEntries(function () use ($inventoryRepository, $inventory, $unit, $user): void {
            $inventoryRepository->save($inventory);
            $sheet = $inventory->recordSheet($unit, null, EquipmentState::InService, null, $user);
            $inventoryRepository->save($inventory);
            $inventory->removeDraft($sheet->id);
            $inventoryRepository->save($inventory);
            $inventory->close(null);
            $inventoryRepository->save($inventory);
        });

        self::assertSame(
            // A change of updated_at only writes no entry.
            ['inventory.created', 'inventory_sheet.created', 'inventory_sheet.deleted', 'inventory.changed'],
            array_column($entries, 'action'),
        );
        self::assertSame(
            '{"state": "in_service", "status": "draft", "comment": null, "actor_id": "'.$user->id.'", "quantity": null, "photo_path": null, "inventory_id": "'.$inventory->id.'", "validated_at": null, "equipment_unit_id": "'.$unit->id.'"}',
            $entries[1]['changes'],
        );
        self::assertSame('{"label": "M1"}', $entries[2]['changes']);
        self::assertSame('{"status": ["in_progress", "closed"], "closed_at": [null, "2026-12-13 10:00:00"]}', $entries[3]['changes']);
        self::assertSame(array_fill(0, 4, (string) $association->id), array_column($entries, 'association_id'));
    }

    public function testTheDefectReportsHaveTheirOwnLifecycle(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $association = $this->association();
        $equipment = Equipment::pooled($this->category($association, ProcessingMode::Pooled), new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15')));
        $unit = $equipment->addUnit('M1', EquipmentState::InService);
        $this->equipmentRepository->save($equipment);
        $member = User::forAssociation($association, new Email('john@example.com'), 'John', 'Doe');
        $this->userRepository->save($member);
        $defectReportRepository = self::getContainer()->get(DefectReportRepository::class);
        $report = DefectReport::submit($equipment, $unit, 'Torn strap', 'Torn.', new Reporter('Camille', 'Martin', new Email('camille@example.com')));

        $entries = $this->newEntries(function () use ($defectReportRepository, $report, $member): void {
            // The public form has no logged-in user.
            $defectReportRepository->save($report);
            $this->logIn($member);
            $report->acknowledge($member);
            $defectReportRepository->save($report);
        });

        self::assertSame(['defect_report.created', 'defect_report.changed'], array_column($entries, 'action'));
        self::assertSame([null, (string) $member->id], array_column($entries, 'actor_id'));
        self::assertSame([
            'association_id' => (string) $association->id,
            'description' => 'Torn.',
            'equipment_id' => (string) $equipment->id,
            'equipment_unit_id' => (string) $unit->id,
            'photo_path' => null,
            'processed_at' => null,
            'processed_by_id' => null,
            'reporter_email' => 'camille@example.com',
            'reporter_first_name' => 'Camille',
            'reporter_last_name' => 'Martin',
            'reporter_phone' => null,
            'status' => 'pending',
            'title' => 'Torn strap',
        ], self::decodeSorted($entries[0]['changes']));
        self::assertSame([
            'processed_at' => [null, '2026-12-14 10:00:00'],
            'processed_by_id' => [null, (string) $member->id],
            'status' => ['pending', 'acknowledged'],
        ], self::decodeSorted($entries[1]['changes']));
        self::assertSame([(string) $association->id, (string) $association->id], array_column($entries, 'association_id'));
    }

    public function testTheMaintenanceAndItsOperationsHaveTheirOwnLifecycle(): void
    {
        self::mockTime('2026-12-15 10:00:00');
        $association = $this->association();
        $equipment = Equipment::individual($this->category($association, ProcessingMode::Individual), new EquipmentDetails('Newmatic', new \DateTimeImmutable('2024-03-15')), null, EquipmentState::InService);
        $this->equipmentRepository->save($equipment);
        $operationRepository = self::getContainer()->get(MaintenanceOperationRepository::class);
        $maintenanceRepository = self::getContainer()->get(MaintenanceRepository::class);
        $planned = MaintenanceOperation::plan($equipment, null, 'Bougies', new \DateTimeImmutable('2027-01-15'), 'Kit');

        $entries = $this->newEntries(function () use ($operationRepository, $maintenanceRepository, $planned, $equipment): void {
            $operationRepository->save($planned);
            $maintenance = Maintenance::record($equipment, null, new \DateTimeImmutable('2026-12-14'), Performer::named('Yohan'), null, [['operation' => $planned, 'remark' => 'Kit', 'cost' => 1600]], []);
            $maintenanceRepository->save($maintenance);
            $maintenanceRepository->remove($maintenance);
        });

        self::assertSame(
            // Doctrine deletes the operations before their maintenance.
            ['maintenance_operation.created', 'maintenance.created', 'maintenance_operation.changed', 'maintenance_operation.deleted', 'maintenance.deleted'],
            array_column($entries, 'action'),
        );
        self::assertSame([
            'cost' => [null, 1600],
            'date' => ['2027-01-15', '2026-12-14'],
            'maintenance_id' => [null, $entries[1]['target_id']],
        ], self::decodeSorted($entries[2]['changes']));
        self::assertSame(['label' => 'Bougies'], self::decodeSorted($entries[3]['changes']));
        self::assertSame(['label' => 'Newmatic 2026-12-14'], self::decodeSorted($entries[4]['changes']));
        self::assertSame(array_fill(0, 5, (string) $association->id), array_column($entries, 'association_id'));
    }

    public function testADeletionWritesTheLabelOfTheTarget(): void
    {
        $association = $this->association();
        $category = $this->category($association, ProcessingMode::Individual);
        $equipment = Equipment::individual($category, new EquipmentDetails('Minibus', new \DateTimeImmutable('2024-03-15')), null, EquipmentState::Planned);
        $this->equipmentRepository->save($equipment);
        $user = User::forAssociation($association, new Email('john@example.com'), 'John', 'Doe');
        $this->userRepository->save($user);

        $entries = $this->newEntries(function () use ($equipment, $category, $user): void {
            $this->equipmentRepository->remove($equipment);
            $this->categoryRepository->remove($category);
            $this->em->remove($user);
            $this->em->flush();
        });

        self::assertSame(
            [
                ['equipment.deleted', (string) $equipment->id, '{"label": "Minibus"}'],
                ['category.deleted', (string) $category->id, '{"label": "Catégorie"}'],
                ['user.deleted', (string) $user->id, '{"label": "john@example.com"}'],
            ],
            array_map(static fn (array $entry): array => [$entry['action'], $entry['target_id'], $entry['changes']], $entries),
        );
    }

    public function testTheEventOfAChildEntityCarriesTheIdOfItsParent(): void
    {
        $association = $this->association();
        $equipment = Equipment::pooled($this->category($association, ProcessingMode::Pooled), new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15')));
        $unit = $equipment->addUnit('M1', EquipmentState::InService);
        $user = User::forAssociation($association, new Email('john@example.com'), 'John', 'Doe');
        $this->userRepository->save($user);
        $inventoryRepository = self::getContainer()->get(InventoryRepository::class);
        $inventory = Inventory::start($equipment, $user);
        $parents = [];
        // The dispatcher dispatches each event by its class.
        foreach ([EquipmentUnitCreated::class, InventoryCreated::class, InventorySheetCreated::class, InventorySheetDeleted::class] as $class) {
            self::getContainer()->get(EventDispatcherInterface::class)->addListener(
                $class,
                static function (LifecycleEvent $event) use (&$parents): void {
                    $parents[$event->action()] = $event->parentId;
                },
            );
        }

        $this->equipmentRepository->save($equipment);
        $inventoryRepository->save($inventory);
        $sheet = $inventory->recordSheet($unit, null, EquipmentState::InService, null, $user);
        $inventoryRepository->save($inventory);
        $inventory->removeDraft($sheet->id);
        $inventoryRepository->save($inventory);

        self::assertSame([
            'equipment_unit.created' => (string) $equipment->id,
            'inventory.created' => null,
            'inventory_sheet.created' => (string) $inventory->id,
            'inventory_sheet.deleted' => (string) $inventory->id,
        ], $parents);
    }

    public function testDeletingAnAssociationDispatchesAnEventAndDeletesItsAuditLog(): void
    {
        $association = $this->association();
        $this->category($association, ProcessingMode::Individual);
        $deleted = [];
        self::getContainer()->get(EventDispatcherInterface::class)->addListener(
            AssociationDeleted::class,
            static function (AssociationDeleted $event) use (&$deleted): void {
                $deleted[] = $event->changes;
            },
        );

        $this->em->remove($association);
        $this->em->flush();

        self::assertSame([['label' => 'Club de voile']], $deleted);
        self::assertSame(0, $this->em->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM audit_log WHERE association_id = :id OR target_id = :id',
            ['id' => (string) $association->id],
        ));
    }

    public function testAReadWritesNothing(): void
    {
        $association = $this->association();
        $category = $this->category($association, ProcessingMode::Individual);
        $this->em->clear();

        $entries = $this->newEntries(function () use ($association, $category): void {
            $this->categoryRepository->get($association->id, $category->id);
            $this->categoryRepository->listByAssociation($association->id);
            $this->em->flush();
        });

        self::assertSame([], $entries);
    }

    public function testAFailedSaveWritesNoEntry(): void
    {
        $this->associationRepository->save(Association::register('Club de voile', $this->slugGenerator, new Rna('W751234567')));
        $other = $this->association();
        $before = $this->entryCount();

        // Doctrine runs the inserts, the entry included, before the updates: the update fails after the entry is written.
        $other->changeLegalIdentifiers(new Rna('W751234567'), null);
        try {
            $this->em->flush();
            self::fail('The RNA is unique.');
        } catch (UniqueConstraintViolationException) {
        }

        self::assertSame($before, $this->entryCount());
    }

    private function association(): Association
    {
        $association = Association::register('Club de voile', $this->slugGenerator);
        $this->associationRepository->save($association);

        return $association;
    }

    private function category(Association $association, ProcessingMode $processingMode): Category
    {
        $category = new Category($association, 'Catégorie', $processingMode);
        $this->categoryRepository->save($category);

        return $category;
    }

    private function logIn(User $user): void
    {
        self::getContainer()->get(TokenStorageInterface::class)->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    }

    private function entryCount(): mixed
    {
        return $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM audit_log');
    }

    /**
     * The changes of an entry, sorted by column: PostgreSQL sorts the keys of a jsonb value by length first.
     *
     * @return array<mixed>
     */
    private static function decodeSorted(mixed $changes): array
    {
        \assert(\is_string($changes));
        $decoded = json_decode($changes, true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($decoded));
        ksort($decoded);

        return $decoded;
    }

    /**
     * @return list<array<string, mixed>> the entries that $act wrote, in the order of writing
     */
    private function newEntries(callable $act): array
    {
        $connection = $this->em->getConnection();
        $before = $connection->fetchFirstColumn('SELECT id FROM audit_log');
        $act();

        $entries = [];
        foreach ($connection->fetchAllAssociative('SELECT * FROM audit_log ORDER BY id') as $entry) {
            if (!\in_array($entry['id'], $before, true)) {
                unset($entry['id']);
                $entries[] = $entry;
            }
        }

        return $entries;
    }
}
