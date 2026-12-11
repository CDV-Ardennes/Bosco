<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\ManufacturingYear;
use App\Infrastructure\Doctrine\Type\ManufacturingYearType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ManufacturingYearType::class)]
final class ManufacturingYearTypeTest extends TestCase
{
    private const string VALUE = '2019';

    private ManufacturingYearType $type;
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        $this->type = new ManufacturingYearType();
        $this->platform = new PostgreSQLPlatform();
    }

    public function testItDeclaresTheColumnType(): void
    {
        self::assertSame('VARCHAR(4)', $this->type->getSQLDeclaration(['length' => 4], $this->platform));
    }

    public function testItConvertsAManufacturingYearToItsDatabaseValue(): void
    {
        self::assertSame(self::VALUE, $this->type->convertToDatabaseValue(new ManufacturingYear(self::VALUE), $this->platform));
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

    public function testItConvertsADatabaseValueToAManufacturingYear(): void
    {
        $value = $this->type->convertToPHPValue(self::VALUE, $this->platform);

        self::assertInstanceOf(ManufacturingYear::class, $value);
        self::assertSame(self::VALUE, $value->value);
    }

    public function testItConvertsNullFromTheDatabase(): void
    {
        self::assertNull($this->type->convertToPHPValue(null, $this->platform));
    }

    public function testItLeavesAManufacturingYearUntouched(): void
    {
        $value = new ManufacturingYear(self::VALUE);

        self::assertSame($value, $this->type->convertToPHPValue($value, $this->platform));
    }

    public function testItRejectsAnInvalidDatabaseValue(): void
    {
        $this->expectException(ValueNotConvertible::class);

        $this->type->convertToPHPValue('nineteen', $this->platform);
    }
}
