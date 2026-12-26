<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\StorageLocation;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Domain\Model\StorageLocation;
use App\Domain\Repository\StorageLocationRepository;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\NoInput;

/**
 * @implements ProcessorInterface<NoInput, ListLocations>
 */
final readonly class ListLocationsProcessor implements ProcessorInterface
{
    public function __construct(
        private StorageLocationRepository $storageLocationRepository,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ListLocations
    {
        $associationId = $this->currentMember->association()->id;
        $counts = $this->storageLocationRepository->countEquipment($associationId);

        return new ListLocations(array_map(
            static fn (StorageLocation $location): LocationView => new LocationView((string) $location->id, $location->name, $counts[(string) $location->id] ?? 0),
            $this->storageLocationRepository->listByAssociation($associationId),
        ));
    }
}
