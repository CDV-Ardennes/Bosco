<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\ManufacturingYear;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\ShortCode;
use App\Domain\ValueObject\Siret;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Doctrine\Type\AbstractStringValueType;
use App\Infrastructure\Doctrine\Type\EmailType;
use App\Infrastructure\Doctrine\Type\ManufacturingYearType;
use App\Infrastructure\Doctrine\Type\RnaType;
use App\Infrastructure\Doctrine\Type\ShortCodeType;
use App\Infrastructure\Doctrine\Type\SiretType;
use App\Infrastructure\Doctrine\Type\SlugType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AbstractStringValueType::class)]
final class AbstractStringValueTypeTest extends TestCase
{
    /**
     * @return iterable<string, array{AbstractStringValueType<object{value: string}>, class-string<object{value: string}>, string, string}>
     */
    public static function types(): iterable
    {
        yield 'email' => [new EmailType(), Email::class, 'john@example.com', 'not-an-email'];
        yield 'manufacturing year' => [new ManufacturingYearType(), ManufacturingYear::class, '2019', 'nineteen'];
        yield 'rna' => [new RnaType(), Rna::class, 'W751234567', 'X123'];
        yield 'short code' => [new ShortCodeType(), ShortCode::class, '7KQ2MX', 'ILOU00'];
        yield 'siret' => [new SiretType(), Siret::class, '73282932000074', '73282932000075'];
        yield 'slug' => [new SlugType(), Slug::class, 'club-de-voile', 'Not A Slug'];
    }

    /**
     * @param AbstractStringValueType<object{value: string}> $type
     * @param class-string<object{value: string}>            $class
     */
    #[DataProvider('types')]
    public function testItConvertsBothWays(AbstractStringValueType $type, string $class, string $valid, string $invalid): void
    {
        $platform = new PostgreSQLPlatform();

        self::assertSame('VARCHAR(20)', $type->getSQLDeclaration(['length' => 20], $platform));
        self::assertSame($valid, $type->convertToDatabaseValue(new $class($valid), $platform));
        self::assertNull($type->convertToDatabaseValue(null, $platform));

        $value = $type->convertToPHPValue($valid, $platform);
        self::assertInstanceOf($class, $value);
        self::assertSame($valid, $value->value);
        self::assertNull($type->convertToPHPValue(null, $platform));

        $untouched = new $class($valid);
        self::assertSame($untouched, $type->convertToPHPValue($untouched, $platform));
    }

    /**
     * @param AbstractStringValueType<object{value: string}> $type
     */
    #[DataProvider('types')]
    public function testItRejectsAStringToTheDatabase(AbstractStringValueType $type, string $class, string $valid, string $invalid): void
    {
        $this->expectException(InvalidType::class);

        $type->convertToDatabaseValue($valid, new PostgreSQLPlatform());
    }

    /**
     * @param AbstractStringValueType<object{value: string}> $type
     */
    #[DataProvider('types')]
    public function testItRejectsAnInvalidDatabaseValue(AbstractStringValueType $type, string $class, string $valid, string $invalid): void
    {
        $this->expectException(ValueNotConvertible::class);

        $type->convertToPHPValue($invalid, new PostgreSQLPlatform());
    }
}
