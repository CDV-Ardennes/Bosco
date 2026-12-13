<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Association;

abstract readonly class AssociationEvent implements DomainEvent
{
    public function __construct(public Association $association)
    {
    }

    public function association(): ?Association
    {
        return $this->association;
    }

    public function targetType(): string
    {
        return 'association';
    }

    public function targetId(): string
    {
        return (string) $this->association->id;
    }
}
