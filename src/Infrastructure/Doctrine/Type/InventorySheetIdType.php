<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Id\InventorySheetId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\GuidType;

#[AsDbalType(self::NAME)]
final class InventorySheetIdType extends GuidType
{
    public const string NAME = 'inventory_sheet_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof InventorySheetId) {
            return (string) $value;
        }

        throw InvalidType::new($value, self::NAME, ['null', InventorySheetId::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?InventorySheetId
    {
        if (null === $value || $value instanceof InventorySheetId) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', InventorySheetId::class]);
        }

        try {
            return new InventorySheetId($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
