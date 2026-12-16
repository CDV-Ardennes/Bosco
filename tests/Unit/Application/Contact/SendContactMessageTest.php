<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Contact;

use App\Application\Contact\SendContactMessage;
use App\Domain\Model\ContactSubject;
use App\Domain\Service\ContactMailer;
use App\Domain\ValueObject\ContactMessage;
use App\Domain\ValueObject\Email;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(SendContactMessage::class)]
final class SendContactMessageTest extends TestCase
{
    public function testItSendsTheMessageWithTheCurrentTime(): void
    {
        $mailer = $this->createMock(ContactMailer::class);
        $mailer->expects($this->once())->method('send')->with(self::callback(static function (ContactMessage $message): bool {
            self::assertSame('Camille Martin', $message->name);
            self::assertSame('camille@example.com', $message->email->value);
            self::assertSame(ContactSubject::Question, $message->subject);
            self::assertNull($message->association);
            self::assertSame('Comment ajouter un membre ?', $message->message);
            self::assertEquals(new \DateTimeImmutable('2026-12-16 14:30'), $message->sentAt);

            return true;
        }));

        $sendContactMessage = new SendContactMessage($mailer, new MockClock(new \DateTimeImmutable('2026-12-16 14:30')));
        $sendContactMessage('Camille Martin', new Email('camille@example.com'), ContactSubject::Question, '', 'Comment ajouter un membre ?');
    }
}
