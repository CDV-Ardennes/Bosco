<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\Siret;
use App\Domain\ValueObject\Slug;

interface AssociationRepository
{
    /**
     * @throws AssociationException when the association does not exist
     */
    public function get(AssociationId $id): Association;

    /**
     * @throws AssociationException when no association has this slug
     */
    public function getBySlug(Slug $slug): Association;

    /**
     * Lists every association of the platform, by name, for the super admins.
     *
     * @return list<Association>
     */
    public function listAll(): array;

    public function slugExists(Slug $slug): bool;

    /**
     * Searches every association of the platform.
     *
     * @param AssociationId|null $exceptId the edited association, which the check leaves out
     */
    public function rnaExists(Rna $rna, ?AssociationId $exceptId = null): bool;

    /**
     * Searches every association of the platform.
     *
     * @param AssociationId|null $exceptId the edited association, which the check leaves out
     */
    public function siretExists(Siret $siret, ?AssociationId $exceptId = null): bool;

    public function save(Association $association): void;

    /**
     * Deletes the association, and every row of the association with it (ON DELETE CASCADE): its users, equipment,
     * notifications, conversations... Only the reset of the demo deletes an association (ADR 0033).
     */
    public function remove(Association $association): void;
}
