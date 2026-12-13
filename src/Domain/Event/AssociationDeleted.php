<?php
declare(strict_types=1);

namespace App\Domain\Event;

/**
 * The audit log doesn't record it: deleting an association deletes its audit log (ON DELETE CASCADE).
 */
final readonly class AssociationDeleted extends LifecycleEvent
{
    public function action(): string
    {
        return 'association.deleted';
    }
}
