<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Rna;
use App\Infrastructure\Doctrine\Type\RnaType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RnaType::class)]
final class RnaTypeTest extends TestCase
{
    private const string VALUE = 'W751234567';

    private RnaType $type;
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        $this->type = new RnaType();
        $this->platform = new PostgreSQLPlatform();
    }

    public function testItDeclaresTheColumnType(): void
    {
        self::assertSame('VARCHAR(10)', $this->type->getSQLDeclaration(['length' => 10], $this->platform));
    }

    public function testItConvertsARnaToItsDatabaseValue(): void
    {
        self::assertSame(self::VALUE, $this->type->convertToDatabaseValue(new Rna(self::VALUE), $this->platform));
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

    public function testItConvertsADatabaseValueToARna(): void
    {
        $value = $this->type->convertToPHPValue(self::VALUE, $this->platform);

        self::assertInstanceOf(Rna::class, $value);
        self::assertSame(self::VALUE, $value->value);
    }

    public function testItConvertsNullFromTheDatabase(): void
    {
        self::assertNull($this->type->convertToPHPValue(null, $this->platform));
    }

    public function testItLeavesARnaUntouched(): void
    {
        $value = new Rna(self::VALUE);

        self::assertSame($value, $this->type->convertToPHPValue($value, $this->platform));
    }

    public function testItRejectsAnInvalidDatabaseValue(): void
    {
        $this->expectException(ValueNotConvertible::class);

        $this->type->convertToPHPValue('X123', $this->platform);
    }
}
