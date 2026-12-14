<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Model\Association;
use App\Domain\Model\Notification;
use App\Domain\Notification\AssociationNotificationPayload;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(Notification::class)]
final class NotificationTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testItCopiesThePayload(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $payload = $this->payload();

        $notification = Notification::notify($payload);

        self::assertSame($payload->association(), $notification->association);
        self::assertSame('notification.test.title', $notification->title);
        self::assertSame('notification.test.description', $notification->description);
        self::assertSame(['%equipment%' => 'Minibus'], $notification->parameters);
        self::assertSame('equipment_show', $notification->actionRoute);
        self::assertSame(['id' => '0193d1a2-0000-7000-8000-000000000001'], $notification->actionParams);
        self::assertFalse($notification->isRead());
        self::assertNull($notification->readAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-14 10:00:00'), $notification->createdAt);
    }

    public function testMarkingAsReadKeepsTheFirstReadingTime(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $notification = Notification::notify($this->payload());

        self::mockTime('2026-12-14 11:00:00');
        $notification->markAsRead();
        self::mockTime('2026-12-14 12:00:00');
        $notification->markAsRead();

        self::assertTrue($notification->isRead());
        self::assertEquals(new \DateTimeImmutable('2026-12-14 11:00:00'), $notification->readAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-14 11:00:00'), $notification->updatedAt);
    }

    private function payload(): AssociationNotificationPayload
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));
        $payload = self::createStub(AssociationNotificationPayload::class);
        $payload->method('association')->willReturn(Association::register('Club de voile', $slugGenerator));
        $payload->method('titleKey')->willReturn('notification.test.title');
        $payload->method('descriptionKey')->willReturn('notification.test.description');
        $payload->method('parameters')->willReturn(['%equipment%' => 'Minibus']);
        $payload->method('actionRoute')->willReturn('equipment_show');
        $payload->method('actionParams')->willReturn(['id' => '0193d1a2-0000-7000-8000-000000000001']);

        return $payload;
    }
}
