<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Email;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Email::class)]
final class EmailTest extends TestCase
{
    #[TestWith(['john@example.com'])]
    #[TestWith(['john.doe+tag@sub.example.co.uk'])]
    public function testItAcceptsAValidEmail(string $value): void
    {
        self::assertSame($value, new Email($value)->value);
    }

    public function testItIsLowercasedAndTrimmed(): void
    {
        self::assertSame('john.doe@example.com', new Email(' John.Doe@Example.COM ')->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidEmails(): iterable
    {
        yield 'empty' => [''];
        yield 'missing at' => ['john.example.com'];
        yield 'missing domain' => ['john@'];
        yield 'missing local part' => ['@example.com'];
        yield 'whitespace' => ['john doe@example.com'];
    }

    #[DataProvider('invalidEmails')]
    public function testItRejectsAnInvalidEmail(string $value): void
    {
        try {
            new Email($value);
            self::fail('ValueObjectException was not thrown');
        } catch (ValueObjectException $e) {
            self::assertSame($value, $e->received);
            self::assertSame('Invalid email address', $e->reason);
        }
    }
}
