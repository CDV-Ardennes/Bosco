<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Association;

final readonly class AssociationRegistered extends AssociationEvent
{
    /** @var array<string, mixed> */
    private array $values;

    public function __construct(Association $association)
    {
        parent::__construct($association);
        // The values at the time of the change, not at the time of the save.
        $this->values = [
            'name' => $this->association->name,
            'slug' => $this->association->slug->value,
            'rna' => $this->association->rna?->value,
            'siret' => $this->association->siret?->value,
            'host' => $this->association->host?->value,
        ];
    }

    public function action(): string
    {
        return 'association.registered';
    }

    public function changes(): array
    {
        return $this->values;
    }
}
