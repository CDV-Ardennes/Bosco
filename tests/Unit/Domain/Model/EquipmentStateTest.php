<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Model\EquipmentState;
use Finite\State;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EquipmentState::class)]
final class EquipmentStateTest extends TestCase
{
    public function testItDefinesTheApprovedLifecycle(): void
    {
        $graph = [];
        foreach (EquipmentState::getTransitions() as $transition) {
            $graph[$transition->getName()] = [
                array_map(static fn (State&\BackedEnum $state): string|int => $state->value, $transition->getSourceStates()),
                $transition->getTargetState()->value,
            ];
        }

        self::assertSame([
            'commission' => [['planned'], 'in_service'],
            'put_out_of_service' => [['in_service'], 'out_of_service'],
            'send_to_maintenance' => [['in_service', 'out_of_service'], 'in_maintenance'],
            'return_to_service' => [['out_of_service', 'in_maintenance'], 'in_service'],
            'decommission' => [['planned', 'in_service', 'out_of_service', 'in_maintenance'], 'decommissioned'],
        ], $graph);
    }

    public function testOnlyPlannedAndInServiceAreInitialStates(): void
    {
        self::assertSame([EquipmentState::Planned, EquipmentState::InService], EquipmentState::initialStates());
        self::assertTrue(EquipmentState::Planned->isInitial());
        self::assertFalse(EquipmentState::Decommissioned->isInitial());
    }
}
