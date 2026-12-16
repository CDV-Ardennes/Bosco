<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\AuditLogId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<AuditLogId>
 */
#[AsDbalType(self::NAME)]
final class AuditLogIdType extends AbstractIdType
{
    public const string NAME = 'audit_log_id';

    protected function valueClass(): string
    {
        return AuditLogId::class;
    }
}
