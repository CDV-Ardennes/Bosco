<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Audit;

use App\Application\Audit\RecordAuditLog;
use App\Domain\Event\RecordedEvent;
use App\Domain\Model\AuditLog;
use App\Domain\Model\User;
use App\Domain\Repository\AuditLogRepository;
use App\Domain\ValueObject\Email;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecordAuditLog::class)]
final class RecordAuditLogTest extends TestCase
{
    public function testItAddsAnEntryForTheRecordedEvent(): void
    {
        $user = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin', 'hash');
        $recorded = new RecordedEvent($user->releaseEvents()[0], $user, new \DateTimeImmutable('2026-12-13 10:00:00'));
        $repository = $this->createMock(AuditLogRepository::class);
        $repository->expects($this->once())
            ->method('add')
            ->with(self::callback(static fn (AuditLog $entry): bool => 'user.created' === $entry->action
                && $user === $entry->actor
                && (string) $user->id === $entry->targetId));

        new RecordAuditLog($repository)($recorded);
    }
}
