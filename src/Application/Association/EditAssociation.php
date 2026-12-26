<?php
declare(strict_types=1);

namespace App\Application\Association;

use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\Repository\AssociationRepository;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\Siret;

/**
 * Changes the name and the legal identifiers of an association. The slug never changes, because the URLs use it. The
 * form checks that the RNA and the SIRET are free (ADR 0009).
 */
final readonly class EditAssociation
{
    public function __construct(private AssociationRepository $associationRepository)
    {
    }

    /**
     * @throws AssociationException when the name is empty
     */
    public function __invoke(Association $association, string $name, ?Rna $rna, ?Siret $siret): void
    {
        $association->rename($name);
        $association->changeLegalIdentifiers($rna, $siret);
        $this->associationRepository->save($association);
    }
}
