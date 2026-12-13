<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Audit;

use App\Application\Audit\RecordAuditLog;
use App\Domain\Event\EquipmentUnitDeleted;
use App\Domain\Model\AuditLog;
use App\Domain\Repository\AuditLogRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecordAuditLog::class)]
final class RecordAuditLogTest extends TestCase
{
    public function testItAddsAnEntryForTheEvent(): void
    {
        $event = new EquipmentUnitDeleted(null, '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d', ['label' => 'M1'], null, new \DateTimeImmutable('2026-12-13 10:00:00'));
        $repository = $this->createMock(AuditLogRepository::class);
        $repository->expects($this->once())
            ->method('add')
            ->with(self::callback(static fn (AuditLog $entry): bool => 'equipment_unit.deleted' === $entry->action
                && 'equipment_unit' === $entry->targetType
                && ['label' => 'M1'] === $entry->changes));

        new RecordAuditLog($repository)($event);
    }
}
