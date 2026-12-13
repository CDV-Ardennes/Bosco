<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\DefectReportException;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Reporter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Reporter::class)]
final class ReporterTest extends TestCase
{
    public function testItTrimsTheTexts(): void
    {
        $reporter = new Reporter(' Camille ', ' Martin ', new Email('camille@example.com'), ' 06 12 34 56 78 ');

        self::assertSame('Camille', $reporter->firstName);
        self::assertSame('Martin', $reporter->lastName);
        self::assertSame('camille@example.com', $reporter->email->value);
        self::assertSame('06 12 34 56 78', $reporter->phone);
    }

    #[TestWith([null])]
    #[TestWith(['  '])]
    public function testThePhoneIsOptional(?string $phone): void
    {
        self::assertNull(new Reporter('Camille', 'Martin', new Email('camille@example.com'), $phone)->phone);
    }

    #[TestWith(['', 'Martin', 'first name'])]
    #[TestWith(['Camille', ' ', 'last name'])]
    public function testTheNamesAreRequired(string $firstName, string $lastName, string $field): void
    {
        $this->expectExceptionObject(DefectReportException::emptyText($field));

        new Reporter($firstName, $lastName, new Email('camille@example.com'));
    }

    public function testTheNamesHaveAMaximumLength(): void
    {
        $this->expectExceptionObject(DefectReportException::textTooLong('last name', Reporter::NAME_MAX_LENGTH));

        new Reporter('Camille', str_repeat('a', Reporter::NAME_MAX_LENGTH + 1), new Email('camille@example.com'));
    }

    public function testThePhoneHasAMaximumLength(): void
    {
        $this->expectExceptionObject(DefectReportException::textTooLong('phone number', Reporter::PHONE_MAX_LENGTH));

        new Reporter('Camille', 'Martin', new Email('camille@example.com'), str_repeat('1', Reporter::PHONE_MAX_LENGTH + 1));
    }
}
