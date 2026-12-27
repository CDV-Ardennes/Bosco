<?php
declare(strict_types=1);

namespace App\Application\Audit;

use App\Domain\Model\AuditLog;
use App\Domain\Model\User;
use App\Domain\Repository\AuditLogRepository;
use Psr\Clock\ClockInterface;

/**
 * Records in the audit log that a super admin starts or ends to act as a user (ADR 0036).
 */
final readonly class RecordImpersonation
{
    public function __construct(
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock,
    ) {
    }

    public function started(User $user, User $impersonator): void
    {
        $this->auditLogRepository->save(AuditLog::impersonationStarted($user, $impersonator, $this->clock->now()));
    }

    public function ended(User $user, User $impersonator): void
    {
        $this->auditLogRepository->save(AuditLog::impersonationEnded($user, $impersonator, $this->clock->now()));
    }
}
