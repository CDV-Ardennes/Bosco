<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;

final readonly class DeleteEquipment
{
    public function __construct(private EquipmentRepository $equipment)
    {
    }

    public function __invoke(AssociationId $associationId, EquipmentId $id): void
    {
        $this->equipment->remove($this->equipment->get($associationId, $id));
    }
}
