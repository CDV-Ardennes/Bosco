<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Model\AuditLog;

/**
 * The audit log is append-only: an entry is never changed or removed (ADR 0013).
 */
interface AuditLogRepository
{
    /**
     * Writes the entry with the save that is in progress, in the same transaction.
     */
    public function add(AuditLog $entry): void;

    /**
     * Writes an entry that comes with no other save.
     */
    public function save(AuditLog $entry): void;
}
