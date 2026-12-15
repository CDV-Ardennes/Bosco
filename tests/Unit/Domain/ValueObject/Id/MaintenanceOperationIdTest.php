<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject\Id;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Id\MaintenanceOperationId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

#[CoversClass(MaintenanceOperationId::class)]
final class MaintenanceOperationIdTest extends TestCase
{
    public function testItIsBuiltFromAValidUuid(): void
    {
        $id = new MaintenanceOperationId('0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d');

        self::assertSame('0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d', (string) $id);
    }

    public function testItNormalizesToLowercaseRfc4122(): void
    {
        self::assertSame(
            '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d',
            (string) new MaintenanceOperationId('0199C7A2-3F4E-7A1B-9C2D-4E5F6A7B8C9D'),
        );
    }

    #[TestWith([''])]
    #[TestWith(['not-a-uuid'])]
    #[TestWith(['0199c7a2-3f4e-7a1b-9c2d'])]
    public function testItRejectsAnInvalidUuid(string $value): void
    {
        try {
            new MaintenanceOperationId($value);
            self::fail('ValueObjectException was not thrown');
        } catch (ValueObjectException $e) {
            self::assertSame($value, $e->received);
            self::assertSame('Invalid UUID format for MaintenanceOperationId', $e->reason);
        }
    }

    public function testCreateGeneratesAUuidV7(): void
    {
        self::assertInstanceOf(UuidV7::class, MaintenanceOperationId::create()->value);
    }

    public function testCreateGeneratesUniqueIds(): void
    {
        self::assertNotEquals((string) MaintenanceOperationId::create(), (string) MaintenanceOperationId::create());
    }
}
