<?php
declare(strict_types=1);

namespace App\Application\Association;

use App\Domain\Model\Association;
use App\Domain\Repository\AssociationRepository;

/**
 * Opens a deactivated association again: its members, access tokens and public pages work as before (ADR 0035).
 */
final readonly class ReactivateAssociation
{
    public function __construct(private AssociationRepository $associationRepository)
    {
    }

    public function __invoke(Association $association): void
    {
        $association->reactivate();
        $this->associationRepository->save($association);
    }
}
