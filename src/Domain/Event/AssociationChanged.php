<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class AssociationChanged extends LifecycleEvent
{
    public function action(): string
    {
        return 'association.changed';
    }
}
