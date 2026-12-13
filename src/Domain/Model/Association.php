<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Event\AssociationHostChanged;
use App\Domain\Event\AssociationLegalIdentifiersChanged;
use App\Domain\Event\AssociationRegistered;
use App\Domain\Event\AssociationRenamed;
use App\Domain\Event\EventRecorder;
use App\Domain\Event\RecordsEvents;
use App\Domain\Exception\AssociationException;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Host;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\Siret;
use App\Domain\ValueObject\Slug;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Clock\Clock;

#[Entity]
#[Table(name: 'association')]
class Association implements RecordsEvents
{
    use EventRecorder;

    #[Id]
    #[Column(type: 'association_id')]
    public private(set) AssociationId $id;

    #[Column(length: 255)]
    public private(set) string $name;

    // The slug is part of the URLs of the association, so it doesn't change when the association is renamed.
    #[Column(type: 'slug', length: Slug::MAX_LENGTH, unique: true)]
    public private(set) Slug $slug;

    #[Column(type: 'rna', length: 10, unique: true, nullable: true)]
    public private(set) ?Rna $rna;

    #[Column(type: 'siret', length: 14, unique: true, nullable: true)]
    public private(set) ?Siret $siret;

    #[Column(type: 'host', length: 253, unique: true, nullable: true)]
    public private(set) ?Host $host;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    private function __construct(string $name, Slug $slug, ?Rna $rna, ?Siret $siret, ?Host $host)
    {
        $this->id = AssociationId::create();
        $this->name = $name;
        $this->slug = $slug;
        $this->rna = $rna;
        $this->siret = $siret;
        $this->host = $host;
        $this->createdAt = $this->updatedAt = Clock::get()->now();
        $this->record(new AssociationRegistered($this));
    }

    public static function register(
        string $name,
        SlugGenerator $slugGenerator,
        ?Rna $rna = null,
        ?Siret $siret = null,
        ?Host $host = null,
    ): self {
        $name = self::validName($name);

        return new self($name, $slugGenerator->generate($name), $rna, $siret, $host);
    }

    public function rename(string $name): void
    {
        $name = self::validName($name);
        if ($name !== $this->name) {
            $this->record(new AssociationRenamed($this, $name));
        }
        $this->name = $name;
        $this->touch();
    }

    public function changeLegalIdentifiers(?Rna $rna, ?Siret $siret): void
    {
        if ($rna?->value !== $this->rna?->value || $siret?->value !== $this->siret?->value) {
            $this->record(new AssociationLegalIdentifiersChanged($this, $rna, $siret));
        }
        $this->rna = $rna;
        $this->siret = $siret;
        $this->touch();
    }

    public function changeHost(?Host $host): void
    {
        if ($host?->value !== $this->host?->value) {
            $this->record(new AssociationHostChanged($this, $host));
        }
        $this->host = $host;
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = Clock::get()->now();
    }

    private static function validName(string $name): string
    {
        $name = trim($name);
        if ('' === $name) {
            throw AssociationException::emptyName();
        }

        return $name;
    }
}
