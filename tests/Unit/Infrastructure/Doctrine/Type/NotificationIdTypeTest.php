<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\NotificationId;
use App\Infrastructure\Doctrine\Type\NotificationIdType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NotificationIdType::class)]
final class NotificationIdTypeTest extends TestCase
{
    private const string VALUE = '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d';

    private NotificationIdType $type;
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        $this->type = new NotificationIdType();
        $this->platform = new PostgreSQLPlatform();
    }

    public function testItDeclaresTheColumnType(): void
    {
        self::assertSame('UUID', $this->type->getSQLDeclaration([], $this->platform));
    }

    public function testItConvertsANotificationIdToItsDatabaseValue(): void
    {
        self::assertSame(self::VALUE, $this->type->convertToDatabaseValue(new NotificationId(self::VALUE), $this->platform));
    }

    public function testItConvertsNullToTheDatabase(): void
    {
        self::assertNull($this->type->convertToDatabaseValue(null, $this->platform));
    }

    public function testItRejectsAnUnsupportedPhpValue(): void
    {
        $this->expectException(InvalidType::class);

        $this->type->convertToDatabaseValue(self::VALUE, $this->platform);
    }

    public function testItConvertsADatabaseValueToANotificationId(): void
    {
        $value = $this->type->convertToPHPValue(self::VALUE, $this->platform);

        self::assertInstanceOf(NotificationId::class, $value);
        self::assertSame(self::VALUE, (string) $value);
    }

    public function testItConvertsNullFromTheDatabase(): void
    {
        self::assertNull($this->type->convertToPHPValue(null, $this->platform));
    }

    public function testItLeavesANotificationIdUntouched(): void
    {
        $value = new NotificationId(self::VALUE);

        self::assertSame($value, $this->type->convertToPHPValue($value, $this->platform));
    }

    public function testItRejectsAnInvalidDatabaseValue(): void
    {
        $this->expectException(ValueNotConvertible::class);

        $this->type->convertToPHPValue('not-a-uuid', $this->platform);
    }
}
