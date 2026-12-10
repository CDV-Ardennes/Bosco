<?php
declare(strict_types=1);

namespace App\Tests\Double;

use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\Repository\AssociationRepository;
use App\Domain\ValueObject\Host;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Slug;

final class InMemoryAssociationRepository implements AssociationRepository
{
    /** @var array<string, Association> */
    private array $associations = [];

    public int $saves = 0;

    public function get(AssociationId $id): Association
    {
        return $this->associations[(string) $id] ?? throw AssociationException::notFound($id);
    }

    public function getBySlug(Slug $slug): Association
    {
        return array_find($this->associations, static fn (Association $a): bool => $a->slug->value === $slug->value)
            ?? throw AssociationException::notFoundBySlug($slug);
    }

    public function findByHost(Host $host): ?Association
    {
        return array_find($this->associations, static fn (Association $a): bool => $a->host?->value === $host->value);
    }

    public function slugExists(Slug $slug): bool
    {
        return array_any($this->associations, static fn (Association $a): bool => $a->slug->value === $slug->value);
    }

    public function save(Association $association): void
    {
        $this->associations[(string) $association->id] = $association;
        ++$this->saves;
    }
}
