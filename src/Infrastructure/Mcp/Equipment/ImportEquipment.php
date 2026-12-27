<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\McpTool;
use App\Application\Inventory\ImportEquipment as ImportEquipmentUseCase;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'import_equipment',
    description: 'Creates up to '.ImportEquipmentUseCase::MAX_ROWS.' pieces of equipment at once (association admins only). It only creates: it never changes an existing equipment. All or nothing: when a row has an error, nothing is saved and the errors are returned by row index. The attribute values are given by name; an unknown name is a row error, and a value that doesn\'t match the type of its attribute goes to the notes and is listed in valuesInNotes. The locations are given by name, without regard to case; a missing location is created and listed in createdLocations.',
    annotations: ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false],
    security: 'is_granted("'.AssociationVoter::ADMIN.'", user.association)',
    input: ImportEquipmentInput::class,
    processor: ImportEquipmentProcessor::class,
)]
final readonly class ImportEquipment
{
    /**
     * @param list<EquipmentSummary>   $equipment        the equipment of the valid rows, in the order of the rows: the ids
     *                                                   exist only when saved is true
     * @param list<ImportRowError>     $errors
     * @param list<ImportValueInNotes> $valuesInNotes    the attribute values that went to the notes, because they don't
     *                                                   match the type of their attribute
     * @param list<string>             $createdLocations the names of the locations that the import created
     */
    public function __construct(
        public bool $saved,
        public array $equipment,
        public array $errors,
        public array $valuesInNotes,
        public array $createdLocations,
    ) {
    }
}
