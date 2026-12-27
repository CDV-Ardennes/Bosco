<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Model\Association;
use App\Domain\Model\AuditLog;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\AuditLogRepository;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Infrastructure\Repository\DoctrineAuditLogRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(DoctrineAuditLogRepository::class)]
final class DoctrineAuditLogRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private AssociationRepository $associationRepository;
    private CategoryRepository $categoryRepository;
    private SlugGenerator $slugGenerator;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->associationRepository = self::getContainer()->get(AssociationRepository::class);
        $this->categoryRepository = self::getContainer()->get(CategoryRepository::class);
        $this->slugGenerator = self::getContainer()->get(SlugGenerator::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItWritesTheEntriesWithTheSaveInProgress(): void
    {
        $clock = self::mockTime('2026-12-13 10:00:00');
        $association = $this->association('Club de voile');
        $category = new Category($association, 'Bateaux', ProcessingMode::Individual);
        $this->categoryRepository->save($category);
        $clock->sleep(60);
        $category->rename('Voiliers');
        $this->categoryRepository->save($category);
        $other = $this->association('Club de kayak');
        $this->categoryRepository->save(new Category($other, 'Kayaks', ProcessingMode::Quantity));
        $this->em->clear();

        $entries = $this->em->getRepository(AuditLog::class)->findBy(['association' => $association->id], ['occurredAt' => 'DESC', 'id' => 'DESC']);

        self::assertSame(
            ['category.changed', 'category.created', 'association.created'],
            array_map(static fn (AuditLog $entry): string => $entry->action, $entries),
        );
        self::assertSame([(string) $association->id], array_values(array_unique(array_map(static fn (AuditLog $entry): string => (string) $entry->association?->id, $entries))));
        self::assertSame(['name' => ['Bateaux', 'Voiliers']], $entries[0]->changes);
        self::assertEquals(new \DateTimeImmutable('2026-12-13 10:01:00'), $entries[0]->occurredAt);
    }

    public function testItSavesAnEntryWithoutAnotherSave(): void
    {
        $user = User::forAssociation($this->association('Club de voile'), new Email('john@example.com'));
        $superAdmin = User::superAdmin(new Email('ada@example.com'));
        $userRepository = self::getContainer()->get(UserRepository::class);
        $userRepository->save($user);
        $userRepository->save($superAdmin);

        self::getContainer()->get(AuditLogRepository::class)->save(AuditLog::impersonationStarted($user, $superAdmin, new \DateTimeImmutable('2026-12-27 10:00:00')));
        $this->em->clear();

        $entries = $this->em->getRepository(AuditLog::class)->findBy(['impersonator' => $superAdmin->id]);
        self::assertSame(['user.impersonation_started'], array_map(static fn (AuditLog $entry): string => $entry->action, $entries));
        self::assertSame('john@example.com', $entries[0]->actor?->email->value);
    }

    private function association(string $name): Association
    {
        $association = Association::register($name, $this->slugGenerator);
        $this->associationRepository->save($association);

        return $association;
    }
}
