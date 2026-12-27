<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\StorageLocation;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\StorageLocationId;
use App\Infrastructure\Validator\UniqueStorageLocationName;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The data of the storage location form. The association and the location are not form fields: the controller sets them,
 * and UniqueStorageLocationName uses them.
 */
#[UniqueStorageLocationName]
final class StorageLocationData
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: StorageLocation::NAME_MAX_LENGTH, normalizer: 'trim')]
    public ?string $name = null;

    public function __construct(
        public readonly AssociationId $associationId,
        public readonly ?StorageLocationId $storageLocationId = null,
    ) {
    }

    public static function fromStorageLocation(StorageLocation $location): self
    {
        $data = new self($location->association->id, $location->id);
        $data->name = $location->name;

        return $data;
    }
}
