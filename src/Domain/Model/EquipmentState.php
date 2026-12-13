<?php
declare(strict_types=1);

namespace App\Domain\Model;

use Finite\State;
use Finite\Transition\Transition;

/**
 * The lifecycle state of a piece of equipment, or of a unit of a pooled equipment (ADR 0012, ADR 0014).
 *
 * Finite reads the transitions from getTransitions() and writes the state of the object.
 */
enum EquipmentState: string implements State
{
    public const string COMMISSION = 'commission';
    public const string PUT_OUT_OF_SERVICE = 'put_out_of_service';
    public const string SEND_TO_MAINTENANCE = 'send_to_maintenance';
    public const string RETURN_TO_SERVICE = 'return_to_service';
    public const string DECLARE_MISSING = 'declare_missing';
    public const string FIND = 'find';
    public const string DECOMMISSION = 'decommission';

    case Planned = 'planned';
    case InService = 'in_service';
    case OutOfService = 'out_of_service';
    case InMaintenance = 'in_maintenance';
    case Missing = 'missing';
    case Decommissioned = 'decommissioned';

    public static function getTransitions(): array
    {
        return [
            new Transition(self::COMMISSION, [self::Planned], self::InService),
            new Transition(self::PUT_OUT_OF_SERVICE, [self::InService, self::InMaintenance], self::OutOfService),
            new Transition(self::SEND_TO_MAINTENANCE, [self::InService, self::OutOfService], self::InMaintenance),
            new Transition(self::RETURN_TO_SERVICE, [self::OutOfService, self::InMaintenance], self::InService),
            new Transition(
                self::DECLARE_MISSING,
                [self::Planned, self::InService, self::OutOfService, self::InMaintenance],
                self::Missing,
            ),
            new Transition(self::FIND, [self::Missing], self::InService),
            new Transition(
                self::DECOMMISSION,
                [self::Planned, self::InService, self::OutOfService, self::InMaintenance, self::Missing],
                self::Decommissioned,
            ),
        ];
    }

    /**
     * The states that a new piece of equipment or a new unit can start in.
     *
     * @return list<self>
     */
    public static function initialStates(): array
    {
        return [self::Planned, self::InService];
    }

    public function isInitial(): bool
    {
        return \in_array($this, self::initialStates(), true);
    }

    /**
     * Whether one transition leads from this state to the target. The inventory forms use it to refuse a result
     * before the StateMachine applies it.
     */
    public function canReach(self $target): bool
    {
        foreach (self::getTransitions() as $transition) {
            if ($target === $transition->getTargetState() && \in_array($this, $transition->getSourceStates(), true)) {
                return true;
            }
        }

        return false;
    }
}
