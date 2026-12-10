<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Host;
use App\Infrastructure\Doctrine\Type\HostType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HostType::class)]
final class HostTypeTest extends TestCase
{
    private const string VALUE = 'materiel.club-voile.fr';

    private HostType $type;
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        $this->type = new HostType();
        $this->platform = new PostgreSQLPlatform();
    }

    public function testItDeclaresTheColumnType(): void
    {
        self::assertSame('VARCHAR(253)', $this->type->getSQLDeclaration(['length' => 253], $this->platform));
    }

    public function testItConvertsAHostToItsDatabaseValue(): void
    {
        self::assertSame(self::VALUE, $this->type->convertToDatabaseValue(new Host(self::VALUE), $this->platform));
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

    public function testItConvertsADatabaseValueToAHost(): void
    {
        $value = $this->type->convertToPHPValue(self::VALUE, $this->platform);

        self::assertInstanceOf(Host::class, $value);
        self::assertSame(self::VALUE, $value->value);
    }

    public function testItConvertsNullFromTheDatabase(): void
    {
        self::assertNull($this->type->convertToPHPValue(null, $this->platform));
    }

    public function testItLeavesAHostUntouched(): void
    {
        $value = new Host(self::VALUE);

        self::assertSame($value, $this->type->convertToPHPValue($value, $this->platform));
    }

    public function testItRejectsAnInvalidDatabaseValue(): void
    {
        $this->expectException(ValueNotConvertible::class);

        $this->type->convertToPHPValue('not a host', $this->platform);
    }
}
