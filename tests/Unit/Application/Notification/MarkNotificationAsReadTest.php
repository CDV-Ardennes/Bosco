<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Notification;

use App\Application\Notification\MarkAllNotificationsAsRead;
use App\Application\Notification\MarkNotificationAsRead;
use App\Application\Notification\NewDefectReportNotification;
use App\Domain\Exception\NotificationException;
use App\Domain\Model\DefectReport;
use App\Domain\Model\Notification;
use App\Domain\Repository\NotificationRepository;
use App\Domain\Service\LiveUpdatePublisher;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\NotificationId;
use App\Domain\ValueObject\Reporter;
use App\Tests\Unit\Application\Inventory\InventoryUseCaseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(MarkNotificationAsRead::class)]
#[CoversClass(MarkAllNotificationsAsRead::class)]
final class MarkNotificationAsReadTest extends InventoryUseCaseTestCase
{
    use ClockSensitiveTrait;

    public function testItMarksTheNotificationOfTheAssociationAsRead(): void
    {
        $notification = self::notification();
        $associationId = $notification->association->id;
        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository->expects($this->once())->method('get')->with($associationId, $notification->id)->willReturn($notification);
        $notificationRepository->expects($this->once())->method('save')->with($notification);
        $liveUpdatePublisher = $this->createMock(LiveUpdatePublisher::class);
        $liveUpdatePublisher->expects($this->once())->method('notificationsChanged')->with($associationId, LiveUpdatePublisher::NOTIFICATION_READ, $notification->id);

        new MarkNotificationAsRead($notificationRepository, $liveUpdatePublisher)($associationId, $notification->id);

        self::assertTrue($notification->isRead());
    }

    public function testANotificationOfAnotherAssociationIsNotFound(): void
    {
        $notification = self::notification();
        $notificationRepository = self::createStub(NotificationRepository::class);
        $notificationRepository->method('get')->willThrowException(NotificationException::notFound($notification->association->id, $notification->id));
        $liveUpdatePublisher = $this->createMock(LiveUpdatePublisher::class);
        $liveUpdatePublisher->expects($this->never())->method('notificationsChanged');

        $this->expectException(NotificationException::class);

        new MarkNotificationAsRead($notificationRepository, $liveUpdatePublisher)($notification->association->id, NotificationId::create());
    }

    public function testItMarksAllTheNotificationsOfTheAssociationAsReadNow(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $associationId = self::notification()->association->id;
        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository->expects($this->once())->method('markAllAsRead')->with($associationId, new \DateTimeImmutable('2026-12-14 10:00:00'));
        $liveUpdatePublisher = $this->createMock(LiveUpdatePublisher::class);
        $liveUpdatePublisher->expects($this->once())->method('notificationsChanged')->with($associationId, LiveUpdatePublisher::NOTIFICATION_ALL_READ);

        new MarkAllNotificationsAsRead($notificationRepository, $liveUpdatePublisher)($associationId);
    }

    private static function notification(): Notification
    {
        $report = DefectReport::submit(self::individual(), null, 'Flat tyre', 'Rear left.', new Reporter('Camille', 'Martin', new Email('camille@example.com')));

        return Notification::notify(NewDefectReportNotification::fromDefectReport($report));
    }
}
