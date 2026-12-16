<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\CategoryId;
use App\Domain\ValueObject\Id\Id;
use App\Infrastructure\Doctrine\Type\AbstractIdType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AbstractIdType::class)]
final class AbstractIdTypeTest extends TestCase
{
    private const string VALUE = '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d';

    /**
     * Every Id type of src/Infrastructure/Doctrine/Type, with the Id class of the same name.
     *
     * @return iterable<string, array{AbstractIdType<Id>, class-string<Id>}>
     */
    public static function types(): iterable
    {
        foreach (glob(__DIR__.'/../../../../../src/Infrastructure/Doctrine/Type/*IdType.php') ?: [] as $file) {
            $name = basename($file, 'Type.php');
            $type = 'App\\Infrastructure\\Doctrine\\Type\\'.$name.'Type';
            \assert(class_exists($type));
            if (!new \ReflectionClass($type)->isAbstract()) {
                /** @var AbstractIdType<Id> $instance */
                $instance = new $type();
                /** @var class-string<Id> $id */
                $id = 'App\\Domain\\ValueObject\\Id\\'.$name;

                yield $name => [$instance, $id];
            }
        }
    }

    /**
     * @param AbstractIdType<Id> $type
     * @param class-string<Id>   $id
     */
    #[DataProvider('types')]
    public function testItConvertsBothWays(AbstractIdType $type, string $id): void
    {
        $platform = new PostgreSQLPlatform();

        self::assertSame('UUID', $type->getSQLDeclaration([], $platform));
        self::assertSame(self::VALUE, $type->convertToDatabaseValue(new $id(self::VALUE), $platform));
        self::assertNull($type->convertToDatabaseValue(null, $platform));

        $value = $type->convertToPHPValue(self::VALUE, $platform);
        self::assertInstanceOf($id, $value);
        self::assertSame(self::VALUE, (string) $value);
        self::assertNull($type->convertToPHPValue(null, $platform));

        $untouched = new $id(self::VALUE);
        self::assertSame($untouched, $type->convertToPHPValue($untouched, $platform));
    }

    /**
     * @param AbstractIdType<Id> $type
     */
    #[DataProvider('types')]
    public function testItRejectsAStringToTheDatabase(AbstractIdType $type, string $id): void
    {
        $this->expectException(InvalidType::class);

        $type->convertToDatabaseValue(self::VALUE, new PostgreSQLPlatform());
    }

    /**
     * @param AbstractIdType<Id> $type
     */
    #[DataProvider('types')]
    public function testItRejectsAnInvalidDatabaseValue(AbstractIdType $type, string $id): void
    {
        $this->expectException(ValueNotConvertible::class);

        $type->convertToPHPValue('not-a-uuid', new PostgreSQLPlatform());
    }

    public function testItRejectsTheIdOfAnotherKind(): void
    {
        $type = iterator_to_array(self::types())['EquipmentId'][0];

        $this->expectException(InvalidType::class);

        $type->convertToDatabaseValue(new CategoryId(self::VALUE), new PostgreSQLPlatform());
    }
}
