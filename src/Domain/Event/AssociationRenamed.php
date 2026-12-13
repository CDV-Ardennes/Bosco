<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Association;

final readonly class AssociationRenamed extends AssociationEvent
{
    public function __construct(Association $association, public string $name)
    {
        parent::__construct($association);
    }

    public function action(): string
    {
        return 'association.renamed';
    }

    public function changes(): array
    {
        return ['name' => $this->name];
    }
}
