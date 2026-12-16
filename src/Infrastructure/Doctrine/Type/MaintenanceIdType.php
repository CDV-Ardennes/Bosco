<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\MaintenanceId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<MaintenanceId>
 */
#[AsDbalType(self::NAME)]
final class MaintenanceIdType extends AbstractIdType
{
    public const string NAME = 'maintenance_id';

    protected function valueClass(): string
    {
        return MaintenanceId::class;
    }
}
