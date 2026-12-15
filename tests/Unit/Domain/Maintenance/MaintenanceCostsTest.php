<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Maintenance;

use App\Domain\Maintenance\MaintenanceCosts;
use App\Domain\Model\Maintenance;
use App\Domain\ValueObject\PerformedOperation;
use App\Domain\ValueObject\Performer;
use App\Tests\Unit\Domain\Model\MaintenanceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(MaintenanceCosts::class)]
final class MaintenanceCostsTest extends MaintenanceTestCase
{
    use ClockSensitiveTrait;

    public function testItSumsTheTotalCostsByYearOfTheMaintenanceDate(): void
    {
        self::mockTime('2026-12-20 10:00:00');
        $boat = $this->boat();
        $maintenance = static fn (string $date, int ...$costs): Maintenance => Maintenance::record(
            $boat,
            null,
            new \DateTimeImmutable($date),
            Performer::named('Yohan'),
            null,
            [],
            array_values(array_map(static fn (int $cost): PerformedOperation => new PerformedOperation('Opération', null, $cost), $costs)),
        );

        self::assertSame(
            [2026 => 8024 + 1311, 2025 => 1600],
            MaintenanceCosts::perYear([$maintenance('2026-02-14', 1311), $maintenance('2026-01-17', 2800, 1594, 3630, 0), $maintenance('2025-07-26', 1600, 0, 0)]),
        );
        self::assertSame([], MaintenanceCosts::perYear([]));
    }
}
