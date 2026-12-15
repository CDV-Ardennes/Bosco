<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Id\MaintenanceOperationId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\GuidType;

#[AsDbalType(self::NAME)]
final class MaintenanceOperationIdType extends GuidType
{
    public const string NAME = 'maintenance_operation_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof MaintenanceOperationId) {
            return (string) $value;
        }

        throw InvalidType::new($value, self::NAME, ['null', MaintenanceOperationId::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?MaintenanceOperationId
    {
        if (null === $value || $value instanceof MaintenanceOperationId) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', MaintenanceOperationId::class]);
        }

        try {
            return new MaintenanceOperationId($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
