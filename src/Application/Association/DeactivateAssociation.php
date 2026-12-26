<?php
declare(strict_types=1);

namespace App\Application\Association;

use App\Domain\Model\Association;
use App\Domain\Repository\AssociationRepository;

/**
 * Closes Bosco to the members of an association and hides its public pages, without deleting anything (ADR 0035).
 */
final readonly class DeactivateAssociation
{
    public function __construct(private AssociationRepository $associationRepository)
    {
    }

    public function __invoke(Association $association): void
    {
        $association->deactivate();
        $this->associationRepository->save($association);
    }
}
