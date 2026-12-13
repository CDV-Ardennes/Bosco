<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Doctrine;

use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Host;
use App\Infrastructure\Doctrine\DomainEventListener;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

#[CoversClass(DomainEventListener::class)]
final class DomainEventListenerTest extends KernelTestCase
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

    public function testASaveWritesTheEventsOfTheAggregateWithoutActorOutsideARequest(): void
    {
        self::mockTime('2026-12-13 10:00:00');
        $association = $this->association();

        $category = new Category($association, 'Bateaux', ProcessingMode::Individual);

        $entries = $this->newEntries(function () use ($category): void {
            $this->categoryRepository->save($category);
        });

        self::assertSame([[
            'action' => 'category.created',
            'target_type' => 'category',
            'target_id' => (string) $category->id,
            'changes' => '{"name": "Bateaux", "description": null, "processing_mode": "individual"}',
            'occurred_at' => '2026-12-13 10:00:00',
            'association_id' => (string) $association->id,
            'actor_id' => null,
        ]], $entries);
    }

    public function testTheEntryReferencesTheLoggedInUser(): void
    {
        $association = $this->association();
        $user = User::forAssociation($association, new Email('john@example.com'), 'John', 'Doe', 'hash');
        $this->userRepository->save($user);
        $this->logIn($user);

        $entries = $this->newEntries(function () use ($association): void {
            $this->categoryRepository->save(new Category($association, 'Bateaux', ProcessingMode::Individual));
        });

        self::assertSame([(string) $user->id], array_column($entries, 'actor_id'));
    }

    public function testEachChangeWritesOneEntryAndASaveWithoutChangeWritesNone(): void
    {
        $category = $this->category($this->association(), ProcessingMode::Pooled);
        $equipment = Equipment::pooled($category, new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15')));
        $this->equipmentRepository->save($equipment);
        $unit = $equipment->addUnit('M1', EquipmentState::InService);
        $this->equipmentRepository->save($equipment);

        $entries = $this->newEntries(function () use ($equipment, $unit): void {
            $equipment->addUnit('M2', EquipmentState::Planned);
            $equipment->removeUnit($unit->id);
            $this->equipmentRepository->save($equipment);
            $equipment->describe(new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15')));
            $this->equipmentRepository->save($equipment);
        });

        self::assertSame(['equipment_unit.added', 'equipment_unit.removed'], array_column($entries, 'action'));
    }

    public function testADeletionWritesAnEntryWithTheLabelOfTheTarget(): void
    {
        $association = $this->association();
        $category = $this->category($association, ProcessingMode::Individual);
        $equipment = Equipment::individual($category, new EquipmentDetails('Minibus', new \DateTimeImmutable('2024-03-15')), null, EquipmentState::Planned);
        $this->equipmentRepository->save($equipment);
        $user = User::forAssociation($association, new Email('john@example.com'), 'John', 'Doe', 'hash');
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
        self::assertSame(array_fill(0, 3, (string) $association->id), array_column($entries, 'association_id'));
    }

    public function testDeletingAnAssociationDeletesItsAuditLog(): void
    {
        $association = $this->association();
        $this->category($association, ProcessingMode::Individual);

        $this->em->remove($association);
        $this->em->flush();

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
        $this->associationRepository->save(Association::register('Club de voile', $this->slugGenerator, host: new Host('voile.example.com')));
        $other = $this->association();
        $before = $this->entryCount();

        // Doctrine runs the inserts, the entry included, before the updates: the update fails after the entry is written.
        $other->changeHost(new Host('voile.example.com'));
        try {
            $this->associationRepository->save($other);
            self::fail('The host is unique.');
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
