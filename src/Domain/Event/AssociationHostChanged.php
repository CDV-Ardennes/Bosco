<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Association;
use App\Domain\ValueObject\Host;

final readonly class AssociationHostChanged extends AssociationEvent
{
    public function __construct(Association $association, public ?Host $host)
    {
        parent::__construct($association);
    }

    public function action(): string
    {
        return 'association.host_changed';
    }

    public function changes(): array
    {
        return ['host' => $this->host?->value];
    }
}
