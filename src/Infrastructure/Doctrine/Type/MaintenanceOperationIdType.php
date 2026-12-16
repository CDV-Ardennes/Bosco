<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\MaintenanceOperationId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<MaintenanceOperationId>
 */
#[AsDbalType(self::NAME)]
final class MaintenanceOperationIdType extends AbstractIdType
{
    public const string NAME = 'maintenance_operation_id';

    protected function valueClass(): string
    {
        return MaintenanceOperationId::class;
    }
}
