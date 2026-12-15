<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\MaintenanceException;
use App\Domain\ValueObject\Performer;
use App\Tests\Unit\Domain\Model\MaintenanceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(Performer::class)]
final class PerformerTest extends MaintenanceTestCase
{
    public function testAPerformerIsAMemberOrATrimmedName(): void
    {
        $member = $this->member();

        self::assertSame([$member, null], [Performer::member($member)->member, Performer::member($member)->name]);
        self::assertSame([null, 'Garage Marine 08'], [Performer::named(' Garage Marine 08 ')->member, Performer::named(' Garage Marine 08 ')->name]);
    }

    #[TestWith([''])]
    #[TestWith(['  '])]
    #[TestWith(['xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx'])]
    public function testANameIsNotEmptyAndNotTooLong(string $name): void
    {
        $this->expectException(MaintenanceException::class);

        Performer::named($name);
    }
}
