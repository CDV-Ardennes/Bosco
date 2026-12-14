<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Notification;

use App\Application\Notification\NotifyAssociation;
use App\Domain\Model\Association;
use App\Domain\Model\Notification;
use App\Domain\Notification\AssociationNotificationPayload;
use App\Domain\Repository\NotificationRepository;
use App\Domain\Service\NotificationMailer;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

#[CoversClass(NotifyAssociation::class)]
final class NotifyAssociationTest extends TestCase
{
    public function testItSavesTheNotificationAndSendsItWhenThePayloadAsks(): void
    {
        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository->expects($this->once())->method('save')->with(self::isInstanceOf(Notification::class));
        $notificationMailer = $this->createMock(NotificationMailer::class);
        $notificationMailer->expects($this->once())->method('sendToAdmins')->with(self::isInstanceOf(Notification::class));

        $notification = new NotifyAssociation($notificationRepository, $notificationMailer, new NullLogger())(self::payload(email: true));

        self::assertInstanceOf(Notification::class, $notification);
        self::assertSame('notification.test.title', $notification->title);
    }

    public function testItSendsNoEmailWhenThePayloadDoesNotAsk(): void
    {
        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository->expects($this->once())->method('save');
        $notificationMailer = $this->createMock(NotificationMailer::class);
        $notificationMailer->expects($this->never())->method('sendToAdmins');

        new NotifyAssociation($notificationRepository, $notificationMailer, new NullLogger())(self::payload(email: false));
    }

    public function testAFailedEmailIsLoggedAndTheNotificationStays(): void
    {
        $notificationMailer = self::createStub(NotificationMailer::class);
        $notificationMailer->method('sendToAdmins')->willThrowException(new \RuntimeException('SMTP down.'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with(self::anything(), self::callback(
            static fn (array $context): bool => $context['exception'] instanceof \RuntimeException,
        ));

        $notification = new NotifyAssociation(self::createStub(NotificationRepository::class), $notificationMailer, $logger)(self::payload(email: true));

        self::assertInstanceOf(Notification::class, $notification);
    }

    public function testAFailedSavingIsLoggedAndSendsNoEmail(): void
    {
        $notificationRepository = self::createStub(NotificationRepository::class);
        $notificationRepository->method('save')->willThrowException(new \RuntimeException('Database down.'));
        $notificationMailer = $this->createMock(NotificationMailer::class);
        $notificationMailer->expects($this->never())->method('sendToAdmins');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        self::assertNull(new NotifyAssociation($notificationRepository, $notificationMailer, $logger)(self::payload(email: true)));
    }

    private static function payload(bool $email): AssociationNotificationPayload
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));
        $payload = self::createStub(AssociationNotificationPayload::class);
        $payload->method('association')->willReturn(Association::register('Club de voile', $slugGenerator));
        $payload->method('titleKey')->willReturn('notification.test.title');
        $payload->method('descriptionKey')->willReturn('notification.test.description');
        $payload->method('parameters')->willReturn([]);
        $payload->method('actionRoute')->willReturn('association_dashboard');
        $payload->method('actionParams')->willReturn([]);
        $payload->method('shouldSendEmail')->willReturn($email);

        return $payload;
    }
}
