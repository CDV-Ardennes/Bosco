<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\ContactMessageException;
use App\Domain\Model\ContactSubject;
use App\Domain\ValueObject\ContactMessage;
use App\Domain\ValueObject\Email;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContactMessage::class)]
final class ContactMessageTest extends TestCase
{
    public function testItTrimsTheTexts(): void
    {
        $message = $this->message(' Camille Martin ', ' Club de voile ', " Bonjour\nJe voudrais un compte. ");

        self::assertSame('Camille Martin', $message->name);
        self::assertSame('Club de voile', $message->association);
        self::assertSame("Bonjour\nJe voudrais un compte.", $message->message);
        self::assertSame(ContactSubject::Registration, $message->subject);
        self::assertSame('camille@example.com', $message->email->value);
        self::assertEquals(new \DateTimeImmutable('2026-12-16 14:30'), $message->sentAt);
    }

    #[TestWith([null])]
    #[TestWith(['  '])]
    public function testTheAssociationIsOptional(?string $association): void
    {
        self::assertNull($this->message(association: $association)->association);
    }

    #[TestWith(['', 'Bonjour', 'name'])]
    #[TestWith(['Camille Martin', ' ', 'message'])]
    public function testTheNameAndTheMessageAreRequired(string $name, string $text, string $field): void
    {
        $this->expectExceptionObject(ContactMessageException::emptyText($field));

        $this->message($name, null, $text);
    }

    #[TestWith(['name', ContactMessage::NAME_MAX_LENGTH])]
    #[TestWith(['association name', ContactMessage::ASSOCIATION_MAX_LENGTH])]
    #[TestWith(['message', ContactMessage::MESSAGE_MAX_LENGTH])]
    public function testTheTextsHaveAMaximumLength(string $field, int $maxLength): void
    {
        $tooLong = str_repeat('é', $maxLength + 1);
        $this->expectExceptionObject(ContactMessageException::textTooLong($field, $maxLength));

        match ($field) {
            'name' => $this->message(name: $tooLong),
            'association name' => $this->message(association: $tooLong),
            default => $this->message(text: $tooLong),
        };
    }

    public function testTheTextsCanReachTheirMaximumLength(): void
    {
        $message = $this->message(
            str_repeat('é', ContactMessage::NAME_MAX_LENGTH),
            str_repeat('é', ContactMessage::ASSOCIATION_MAX_LENGTH),
            str_repeat('é', ContactMessage::MESSAGE_MAX_LENGTH),
        );

        self::assertSame(ContactMessage::MESSAGE_MAX_LENGTH, mb_strlen($message->message));
    }

    private function message(string $name = 'Camille Martin', ?string $association = 'Club de voile', string $text = 'Bonjour'): ContactMessage
    {
        return new ContactMessage($name, new Email('camille@example.com'), ContactSubject::Registration, $association, $text, new \DateTimeImmutable('2026-12-16 14:30'));
    }
}
