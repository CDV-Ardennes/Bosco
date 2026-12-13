<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Exception\CategoryException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class DoctrineCategoryRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private CategoryRepository $repository;
    private AssociationRepository $associationRepository;
    private SlugGenerator $slugGenerator;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->repository = self::getContainer()->get(CategoryRepository::class);
        $this->associationRepository = self::getContainer()->get(AssociationRepository::class);
        $this->slugGenerator = self::getContainer()->get(SlugGenerator::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItRoundTripsACategory(): void
    {
        // The columns store whole seconds.
        self::mockTime('2026-12-10 10:00:00');
        $association = $this->association('Club de voile');
        $category = $this->category($association, 'Bateaux', ProcessingMode::Pooled, 'Dériveurs');
        $this->em->clear();

        $loaded = $this->repository->get(new AssociationId((string) $association->id), new CategoryId((string) $category->id));

        self::assertNotSame($category, $loaded);
        self::assertEquals($category->id, $loaded->id);
        self::assertSame('Bateaux', $loaded->name);
        self::assertSame(ProcessingMode::Pooled, $loaded->processingMode);
        self::assertSame('Dériveurs', $loaded->description);
        self::assertSame((string) $association->id, (string) $loaded->association->id);
        self::assertTrue($this->em->getUnitOfWork()->isUninitializedObject($loaded->association), 'Reading the association id loaded the association.');
        self::assertEquals($category->createdAt, $loaded->createdAt);
        self::assertEquals($category->updatedAt, $loaded->updatedAt);
    }

    public function testACategoryOfAnotherAssociationIsNotFound(): void
    {
        $category = $this->category($this->association('Club de voile'), 'Bateaux');
        $other = $this->association('Club de tennis');

        $this->expectException(CategoryException::class);

        $this->repository->get($other->id, $category->id);
    }

    public function testItListsTheCategoriesOfOneAssociationSortedByName(): void
    {
        $association = $this->association('Club de voile');
        $this->category($association, 'Voiles');
        $this->category($association, 'Bateaux');
        $this->category($association, 'Gilets');
        $this->category($this->association('Club de tennis'), 'Balles');

        $categories = $this->repository->listByAssociation($association->id);

        self::assertSame(['Bateaux', 'Gilets', 'Voiles'], array_map(static fn (Category $category): string => $category->name, $categories));
    }

    #[TestWith(['Bateaux'])]
    #[TestWith(['bateaux'])]
    #[TestWith([' BATEAUX '])]
    #[TestWith(['ÉQUIPEMENTS'])]
    public function testANameExistsWithoutRegardToCase(string $name): void
    {
        $association = $this->association('Club de voile');
        $this->category($association, 'Bateaux');
        $this->category($association, 'Équipements');

        self::assertTrue($this->repository->nameExists($association->id, $name));
    }

    public function testANameExistsOnlyInItsAssociation(): void
    {
        $this->category($this->association('Club de voile'), 'Bateaux');

        self::assertFalse($this->repository->nameExists($this->association('Club de tennis')->id, 'Bateaux'));
    }

    public function testANameExistsCheckCanLeaveOutACategory(): void
    {
        $association = $this->association('Club de voile');
        $category = $this->category($association, 'Bateaux');

        self::assertFalse($this->repository->nameExists($association->id, 'bateaux', $category->id));

        $this->category($association, 'BATEAUX');

        self::assertTrue($this->repository->nameExists($association->id, 'bateaux', $category->id));
    }

    public function testItRemovesACategory(): void
    {
        $association = $this->association('Club de voile');
        $category = $this->category($association, 'Bateaux');
        $kept = $this->category($association, 'Gilets');

        $this->repository->remove($category);

        self::assertSame([$kept], $this->repository->listByAssociation($association->id));
    }

    public function testDeletingAnAssociationDeletesItsCategories(): void
    {
        $association = $this->association('Club de voile');
        $this->category($association, 'Bateaux');
        $this->category($this->association('Club de tennis'), 'Balles');
        $connection = $this->em->getConnection();

        $connection->executeStatement('DELETE FROM association WHERE id = ?', [(string) $association->id]);

        self::assertSame(['Balles'], $connection->fetchFirstColumn('SELECT name FROM category'));
    }

    private function association(string $name): Association
    {
        $association = Association::register($name, $this->slugGenerator);
        $this->associationRepository->save($association);

        return $association;
    }

    private function category(
        Association $association,
        string $name,
        ProcessingMode $processingMode = ProcessingMode::Quantity,
        ?string $description = null,
    ): Category {
        $category = new Category($association, $name, $processingMode, $description);
        $this->repository->save($category);

        return $category;
    }
}
