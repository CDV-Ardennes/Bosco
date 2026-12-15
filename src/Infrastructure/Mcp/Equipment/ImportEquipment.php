<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\McpTool;
use App\Application\Inventory\ImportEquipment as ImportEquipmentUseCase;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'import_equipment',
    description: 'Creates up to '.ImportEquipmentUseCase::MAX_ROWS.' pieces of equipment at once (association admins only). It only creates: it never changes an existing equipment. All or nothing: when a row has an error, nothing is saved and the errors are returned by row index.',
    annotations: ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false],
    security: 'is_granted("'.AssociationVoter::ADMIN.'", user.association)',
    input: ImportEquipmentInput::class,
    processor: ImportEquipmentProcessor::class,
)]
final readonly class ImportEquipment
{
    /**
     * @param list<EquipmentSummary> $equipment the equipment of the valid rows, in the order of the rows: the ids
     *                                          exist only when saved is true
     * @param list<ImportRowError>   $errors
     */
    public function __construct(
        public bool $saved,
        public array $equipment,
        public array $errors,
    ) {
    }
}
