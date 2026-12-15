<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\MaintenanceException;
use App\Domain\ValueObject\PerformedOperation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PerformedOperation::class)]
final class PerformedOperationTest extends TestCase
{
    public function testItTrimsTheNameAndTheRemark(): void
    {
        $operation = new PerformedOperation(' Bougies ', '  ', 0);

        self::assertSame(['Bougies', null, 0], [$operation->name, $operation->remark, $operation->cost]);
    }

    public function testItRefusesANegativeCost(): void
    {
        $this->expectExceptionObject(MaintenanceException::negativeCost());

        new PerformedOperation('Bougies', null, -1);
    }

    public function testItRefusesAnEmptyName(): void
    {
        $this->expectException(MaintenanceException::class);

        new PerformedOperation(' ');
    }
}
