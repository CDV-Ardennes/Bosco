<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Model\AuditLog;
use App\Domain\ValueObject\Id\AssociationId;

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
     * @return list<AuditLog> the most recent first
     */
    public function listByAssociation(AssociationId $associationId, int $limit = 50): array;
}
