<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject\Id;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Id\CategoryId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\Id;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

#[CoversClass(Id::class)]
final class IdTest extends TestCase
{
    private const string VALUE = '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d';

    /**
     * Every Id class of src/Domain/ValueObject/Id.
     *
     * @return iterable<string, array{class-string<Id>}>
     */
    public static function ids(): iterable
    {
        foreach (glob(__DIR__.'/../../../../../src/Domain/ValueObject/Id/*Id.php') ?: [] as $file) {
            $name = basename($file, '.php');
            if ('Id' !== $name) {
                /** @var class-string<Id> $class */
                $class = 'App\\Domain\\ValueObject\\Id\\'.$name;

                yield $name => [$class];
            }
        }
    }

    /**
     * @param class-string<Id> $class
     */
    #[DataProvider('ids')]
    public function testItIsBuiltFromAValidUuid(string $class): void
    {
        self::assertTrue(new \ReflectionClass($class)->isFinal());
        self::assertSame(self::VALUE, (string) new $class(self::VALUE));
        self::assertSame(self::VALUE, (string) new $class(strtoupper(self::VALUE)));
    }

    /**
     * @param class-string<Id> $class
     */
    #[DataProvider('ids')]
    public function testItRejectsAnInvalidUuid(string $class): void
    {
        try {
            new $class('not-a-uuid');
            self::fail('ValueObjectException was not thrown');
        } catch (ValueObjectException $e) {
            self::assertSame('not-a-uuid', $e->received);
            self::assertSame('Invalid UUID format for '.new \ReflectionClass($class)->getShortName(), $e->reason);
        }
    }

    /**
     * @param class-string<Id> $class
     */
    #[DataProvider('ids')]
    public function testCreateGeneratesAUniqueUuidV7OfTheSameClass(string $class): void
    {
        $id = $class::create();

        self::assertInstanceOf($class, $id);
        self::assertInstanceOf(UuidV7::class, $id->value);
        self::assertNotEquals((string) $id, (string) $class::create());
    }

    #[TestWith([''])]
    #[TestWith(['0199c7a2-3f4e-7a1b-9c2d'])]
    public function testItRejectsOtherInvalidUuids(string $value): void
    {
        $this->expectException(ValueObjectException::class);

        new EquipmentId($value);
    }

    public function testItEqualsAnIdOfTheSameClassAndValue(): void
    {
        $id = new EquipmentId(self::VALUE);

        self::assertTrue($id->equals(new EquipmentId(strtoupper(self::VALUE))));
        self::assertFalse($id->equals(EquipmentId::create()));
        self::assertFalse($id->equals(new CategoryId(self::VALUE)));
    }
}
