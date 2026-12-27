<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\StorageLocation;

use ApiPlatform\Metadata\McpTool;
use App\Infrastructure\Mcp\NoInput;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'list_locations',
    description: 'Lists the storage locations of the association, such as "Hangar", with the number of equipment in each one. Use list_equipment with a location id for the equipment stored there.',
    annotations: ['readOnlyHint' => true],
    security: 'is_granted("'.AssociationVoter::MEMBER.'", user.association)',
    input: NoInput::class,
    processor: ListLocationsProcessor::class,
)]
final readonly class ListLocations
{
    /**
     * @param list<LocationView> $locations sorted by name
     */
    public function __construct(public array $locations)
    {
    }
}
