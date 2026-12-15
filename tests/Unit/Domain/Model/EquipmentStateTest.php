<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Model\EquipmentState;
use Finite\State;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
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
            'put_out_of_service' => [['in_service', 'in_maintenance'], 'out_of_service'],
            'send_to_maintenance' => [['in_service', 'out_of_service'], 'in_maintenance'],
            'return_to_service' => [['out_of_service', 'in_maintenance'], 'in_service'],
            'declare_missing' => [['planned', 'in_service', 'out_of_service', 'in_maintenance'], 'missing'],
            'find' => [['missing'], 'in_service'],
            'decommission' => [['planned', 'in_service', 'out_of_service', 'in_maintenance', 'missing'], 'decommissioned'],
        ], $graph);
    }

    #[TestWith([EquipmentState::Planned, EquipmentState::InService, true])]
    #[TestWith([EquipmentState::InMaintenance, EquipmentState::OutOfService, true])]
    #[TestWith([EquipmentState::Missing, EquipmentState::InService, true])]
    #[TestWith([EquipmentState::InService, EquipmentState::Missing, true])]
    #[TestWith([EquipmentState::Planned, EquipmentState::OutOfService, false])]
    #[TestWith([EquipmentState::Missing, EquipmentState::OutOfService, false])]
    #[TestWith([EquipmentState::Decommissioned, EquipmentState::InService, false])]
    #[TestWith([EquipmentState::InService, EquipmentState::InService, false])]
    public function testItSaysWhetherOneTransitionReachesAState(EquipmentState $from, EquipmentState $target, bool $reachable): void
    {
        self::assertSame($reachable, $from->canReach($target));
    }

    public function testTheInitialStates(): void
    {
        self::assertSame([EquipmentState::Planned, EquipmentState::InService, EquipmentState::Missing, EquipmentState::OutOfService], EquipmentState::initialStates());
        self::assertTrue(EquipmentState::Missing->isInitial());
        self::assertFalse(EquipmentState::InMaintenance->isInitial());
        self::assertFalse(EquipmentState::Decommissioned->isInitial());
    }
}
