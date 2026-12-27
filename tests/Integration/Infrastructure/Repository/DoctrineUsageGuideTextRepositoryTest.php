<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Model\Equipment;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\UsageGuideText;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\UsageGuideTextRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\Repository\DoctrineUsageGuideTextRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(DoctrineUsageGuideTextRepository::class)]
final class DoctrineUsageGuideTextRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private UsageGuideTextRepository $repository;
    private Equipment $equipment;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->repository = self::getContainer()->get(UsageGuideTextRepository::class);
        $this->equipment = EquipmentFactory::createOne(['category' => CategoryFactory::createOne(['processingMode' => ProcessingMode::Individual])]);
        $this->equipment->attachUsageGuide('guide.pdf');
        self::getContainer()->get(EquipmentRepository::class)->save($this->equipment);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItFindsTheTextOfAGuideInItsAssociation(): void
    {
        $associationId = $this->equipment->association->id;
        self::assertNull($this->repository->find($associationId, 'guide.pdf'));

        $text = new UsageGuideText($this->equipment);
        $text->record('Hissez la voile.');
        $this->repository->save($text);
        $this->em->clear();

        self::assertSame('Hissez la voile.', $this->repository->find($associationId, 'guide.pdf')?->content);
        self::assertNull($this->repository->find($associationId, 'other.pdf'));
        self::assertNull($this->repository->find(AssociationFactory::createOne()->id, 'guide.pdf'));
    }

    public function testItRemovesTheTextOfAGuide(): void
    {
        $associationId = $this->equipment->association->id;
        $this->repository->save(new UsageGuideText($this->equipment));

        $this->repository->removeByGuidePath($associationId, 'other.pdf');
        self::assertNotNull($this->repository->find($associationId, 'guide.pdf'));

        $this->repository->removeByGuidePath($associationId, 'guide.pdf');
        self::assertNull($this->repository->find($associationId, 'guide.pdf'));
    }

    public function testTheTextIsDeletedWithItsEquipment(): void
    {
        $this->repository->save(new UsageGuideText($this->equipment));

        $this->em->getConnection()->executeStatement('DELETE FROM equipment WHERE id = ?', [(string) $this->equipment->id]);

        self::assertSame(0, $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM usage_guide_text'));
    }
}
