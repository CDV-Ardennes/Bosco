<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Association;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\Siret;

final readonly class AssociationLegalIdentifiersChanged extends AssociationEvent
{
    public function __construct(Association $association, public ?Rna $rna, public ?Siret $siret)
    {
        parent::__construct($association);
    }

    public function action(): string
    {
        return 'association.legal_identifiers_changed';
    }

    public function changes(): array
    {
        return ['rna' => $this->rna?->value, 'siret' => $this->siret?->value];
    }
}
