<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\DefectReport;

use ApiPlatform\Metadata\ApiProperty;

final class CreateDefectReportInput
{
    /** the id of the equipment, see list_equipment */
    #[ApiProperty(required: true)]
    public string $equipmentId;

    /** the id of a unit of a pooled equipment, see get_equipment */
    public ?string $unitId = null;

    /** the label of a unit of a pooled equipment, such as "M4", instead of unitId */
    public ?string $unitLabel = null;

    /** a short summary of the defect */
    #[ApiProperty(required: true)]
    public string $title;

    /** what is wrong, as observed */
    #[ApiProperty(required: true)]
    public string $description;

    /** a JPEG, PNG, WebP or HEIC photo of up to 10 MB, in base64 */
    public ?string $photoBase64 = null;
}
