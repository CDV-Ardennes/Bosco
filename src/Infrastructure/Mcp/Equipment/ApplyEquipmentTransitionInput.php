<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\ApiProperty;
use App\Domain\Model\EquipmentState;

final class ApplyEquipmentTransitionInput
{
    /**
     * The other transitions stay in the web pages and in the inventory sessions (ADR 0021). The server refuses a call
     * whose arguments don't match the schema, so the enum is the only check.
     */
    public const array TRANSITIONS = [EquipmentState::SEND_TO_MAINTENANCE, EquipmentState::RETURN_TO_SERVICE, EquipmentState::PUT_OUT_OF_SERVICE];

    #[ApiProperty(required: true)]
    public string $equipmentId;

    #[ApiProperty(required: true, schema: ['description' => 'the transition to apply', 'type' => 'string', 'enum' => self::TRANSITIONS])]
    public string $transition;

    /** pooled mode: the id of the unit */
    public ?string $unitId = null;

    /** pooled mode: the label of the unit, such as "M4", instead of unitId */
    public ?string $unitLabel = null;

    /** send_to_maintenance and put_out_of_service only: why, such as "torquing the helm screw"; replaces the previous status comment */
    public ?string $statusComment = null;
}
