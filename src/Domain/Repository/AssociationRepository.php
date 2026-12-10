<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\ValueObject\Host;
use App\Domain\ValueObject\Id\AssociationId;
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

    public function findByHost(Host $host): ?Association;

    public function slugExists(Slug $slug): bool;

    public function save(Association $association): void;
}
