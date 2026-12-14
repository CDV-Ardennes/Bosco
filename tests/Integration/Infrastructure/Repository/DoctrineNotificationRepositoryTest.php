<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Application\Notification\NewDefectReportNotification;
use App\Domain\Exception\NotificationException;
use App\Domain\Model\Association;
use App\Domain\Model\Notification;
use App\Domain\Repository\NotificationRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\DefectReportFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\NotificationFactory;
use App\Infrastructure\Repository\DoctrineNotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(DoctrineNotificationRepository::class)]
final class DoctrineNotificationRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private NotificationRepository $repository;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->repository = self::getContainer()->get(NotificationRepository::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItRoundTripsANotification(): void
    {
        // The columns store whole seconds.
        self::mockTime('2026-12-14 10:00:00');
        $report = DefectReportFactory::createOne(['title' => 'Flat tyre']);
        $notification = Notification::notify(NewDefectReportNotification::fromDefectReport($report));
        $notification->markAsRead();
        $this->repository->save($notification);
        $this->em->clear();

        $loaded = $this->repository->get($report->association->id, $notification->id);

        self::assertNotSame($notification, $loaded);
        self::assertSame((string) $report->association->id, (string) $loaded->association->id);
        self::assertSame('notification.new_defect_report.title', $loaded->title);
        self::assertSame('notification.new_defect_report.description', $loaded->description);
        self::assertSame(['%title%' => 'Flat tyre', '%equipment%' => $report->equipment->name], $loaded->parameters);
        self::assertSame('defect_report_show', $loaded->actionRoute);
        self::assertSame(['id' => (string) $report->id], $loaded->actionParams);
        self::assertEquals(new \DateTimeImmutable('2026-12-14 10:00:00'), $loaded->readAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-14 10:00:00'), $loaded->createdAt);
    }

    public function testANotificationOfAnotherAssociationIsNotFound(): void
    {
        $notification = NotificationFactory::createOne();

        $this->expectException(NotificationException::class);

        $this->repository->get(AssociationFactory::createOne()->id, $notification->id);
    }

    public function testItPaginatesTheNotificationsOfOneAssociationTheMostRecentFirst(): void
    {
        $association = AssociationFactory::createOne();
        self::mockTime('2026-12-14 09:00:00');
        $first = $this->notify($association);
        self::mockTime('2026-12-14 10:00:00');
        $second = $this->notify($association);
        self::mockTime('2026-12-14 11:00:00');
        $third = $this->notify($association);
        $this->notify(AssociationFactory::createOne());

        $page = $this->repository->paginateByAssociation($association->id, 1, 2);

        self::assertSame(3, $page->getNbResults());
        self::assertSame([(string) $third->id, (string) $second->id], $this->ids($page));
        self::assertSame([(string) $first->id], $this->ids($this->repository->paginateByAssociation($association->id, 2, 2)));
    }

    public function testItCountsAndMarksAsReadTheUnreadNotificationsOfOneAssociation(): void
    {
        self::mockTime('2026-12-14 09:00:00');
        $association = AssociationFactory::createOne();
        $other = AssociationFactory::createOne();
        $read = $this->notify($association, read: true);
        $this->notify($association);
        $this->notify($association);
        $this->notify($other);

        self::assertSame(2, $this->repository->countUnread($association->id));

        self::mockTime('2026-12-14 10:00:00');
        $this->repository->markAllAsRead($association->id, new \DateTimeImmutable('2026-12-14 10:00:00'));
        $this->em->clear();

        self::assertSame(0, $this->repository->countUnread($association->id));
        self::assertSame(1, $this->repository->countUnread($other->id));
        self::assertEquals(new \DateTimeImmutable('2026-12-14 09:00:00'), $this->repository->get($association->id, $read->id)->readAt);
    }

    public function testDeletingTheAssociationDeletesItsNotifications(): void
    {
        $notification = NotificationFactory::createOne();
        $id = (string) $notification->id;

        $this->em->getConnection()->executeStatement('DELETE FROM association WHERE id = ?', [(string) $notification->association->id]);

        self::assertFalse($this->em->getConnection()->fetchOne('SELECT 1 FROM notification WHERE id = ?', [$id]));
    }

    private function notify(Association $association, bool $read = false): Notification
    {
        $equipment = EquipmentFactory::new()->individual()->create(['category' => CategoryFactory::new(['association' => $association])]);
        $factory = NotificationFactory::new(['payload' => NewDefectReportNotification::fromDefectReport(DefectReportFactory::createOne(['equipment' => $equipment]))]);

        return ($read ? $factory->read() : $factory)->create();
    }

    /**
     * @param iterable<Notification> $notifications
     *
     * @return list<string>
     */
    private function ids(iterable $notifications): array
    {
        $ids = [];
        foreach ($notifications as $notification) {
            $ids[] = (string) $notification->id;
        }

        return $ids;
    }
}
