<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\ApiProperty;

final class ImportEquipmentInput
{
    /**
     * The schema of the tool reads this type. The tool provider maps the top level only, so the rows arrive as arrays,
     * already checked against the schema: ImportEquipmentProcessor reads them as arrays.
     *
     * @var list<ImportEquipmentRowInput> up to 50 rows
     */
    #[ApiProperty(required: true)]
    public array $rows;

    /** check the rows and return the preview, without saving anything */
    public bool $dryRun = false;
}
