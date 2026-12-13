<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Exception\DefectReportException;
use App\Domain\Model\DefectReport;
use App\Domain\Model\DefectReportStatus;
use App\Domain\Model\Equipment;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\DefectReportId;
use App\Domain\ValueObject\Reporter;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Infrastructure\Repository\DoctrineDefectReportRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(DoctrineDefectReportRepository::class)]
final class DoctrineDefectReportRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private DefectReportRepository $repository;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->repository = self::getContainer()->get(DefectReportRepository::class);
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

    public function testItRoundTripsAReport(): void
    {
        // The columns store whole seconds.
        self::mockTime('2026-12-14 10:00:00');
        $equipment = $this->pooled('M1', 'M2');
        [, $m2] = $equipment->units();
        $member = UserFactory::createOne(['association' => $equipment->association]);
        $report = DefectReport::submit($equipment, $m2, 'Torn strap', "The strap is torn.\nKept apart.", new Reporter('Camille', 'Martin', new Email('Camille@Example.com'), '06 12 34 56 78'));
        $report->attachPhoto('a/b/defect-reports/c.jpg');
        $report->acknowledge($member);
        $this->repository->save($report);
        $this->em->clear();

        $loaded = $this->repository->get(new AssociationId((string) $equipment->association->id), new DefectReportId((string) $report->id));

        self::assertNotSame($report, $loaded);
        self::assertSame((string) $equipment->id, (string) $loaded->equipment->id);
        self::assertSame((string) $m2->id, (string) $loaded->unit?->id);
        self::assertSame(DefectReportStatus::Acknowledged, $loaded->status);
        self::assertSame('Torn strap', $loaded->title);
        self::assertSame("The strap is torn.\nKept apart.", $loaded->description);
        self::assertSame('a/b/defect-reports/c.jpg', $loaded->photoPath);
        self::assertSame('Camille', $loaded->reporterFirstName);
        self::assertSame('Martin', $loaded->reporterLastName);
        self::assertSame('camille@example.com', $loaded->reporterEmail->value);
        self::assertSame('06 12 34 56 78', $loaded->reporterPhone);
        self::assertSame((string) $member->id, (string) $loaded->processedBy?->id);
        self::assertEquals(new \DateTimeImmutable('2026-12-14 10:00:00'), $loaded->processedAt);
    }

    public function testAReportOfAnotherAssociationIsNotFound(): void
    {
        $report = $this->report($this->pooled('M1'));
        $this->repository->save($report);

        $this->expectException(DefectReportException::class);

        $this->repository->get(AssociationFactory::createOne()->id, $report->id);
    }

    public function testItListsTheReportsOfOneStatusTheMostRecentFirst(): void
    {
        $clock = self::mockTime('2026-12-14 10:00:00');
        $equipment = $this->pooled('M1');
        $first = $this->report($equipment);
        $this->repository->save($first);
        $clock->sleep(60);
        $ignored = $this->report($equipment);
        $ignored->ignore(UserFactory::createOne(['association' => $equipment->association]));
        $this->repository->save($ignored);
        $clock->sleep(60);
        $second = $this->report($equipment);
        $this->repository->save($second);
        $this->repository->save($this->report($this->pooled('M1')));
        $associationId = $equipment->association->id;

        self::assertSame([$second, $first], $this->repository->listByAssociation($associationId, DefectReportStatus::Pending));
        self::assertSame([$ignored], $this->repository->listByAssociation($associationId, DefectReportStatus::Ignored));
        self::assertSame([], $this->repository->listByAssociation($associationId, DefectReportStatus::Acknowledged));
    }

    public function testRemovingAUnitDeletesItsReports(): void
    {
        $equipment = $this->pooled('M1', 'M2');
        [$m1] = $equipment->units();
        $report = DefectReport::submit($equipment, $m1, 'Torn strap', 'Torn.', new Reporter('Camille', 'Martin', new Email('camille@example.com')));
        $this->repository->save($report);

        $equipment->removeUnit($m1->id);
        self::getContainer()->get(EquipmentRepository::class)->save($equipment);
        $this->em->clear();

        $this->expectException(DefectReportException::class);

        $this->repository->get($equipment->association->id, $report->id);
    }

    public function testDeletingAnEquipmentDeletesItsReports(): void
    {
        $equipment = $this->pooled('M1');
        $report = $this->report($equipment);
        $this->repository->save($report);

        self::getContainer()->get(EquipmentRepository::class)->remove($equipment);
        $this->em->clear();

        $this->expectException(DefectReportException::class);

        $this->repository->get($equipment->association->id, $report->id);
    }

    private function report(Equipment $equipment): DefectReport
    {
        return DefectReport::submit($equipment, null, 'Missing vest', 'One vest is missing.', new Reporter('Camille', 'Martin', new Email('camille@example.com')));
    }

    private function pooled(string ...$labels): Equipment
    {
        $association = AssociationFactory::createOne();

        return EquipmentFactory::createOne([
            'category' => CategoryFactory::createOne(['association' => $association, 'processingMode' => ProcessingMode::Pooled]),
            'unitLabels' => $labels,
        ]);
    }
}
