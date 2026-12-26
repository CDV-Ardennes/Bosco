<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\AssociationException;
use App\Domain\Service\SlugGenerator;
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
class Association
{
    use Timestamps;

    public const int NAME_MAX_LENGTH = 255;

    /** The chatbot quota is a number of millions of tokens (ADR 0024). */
    private const int TOKENS_PER_QUOTA_UNIT = 1_000_000;

    #[Id]
    #[Column(type: 'association_id')]
    public private(set) AssociationId $id;

    #[Column(length: self::NAME_MAX_LENGTH)]
    public private(set) string $name;

    // The slug is part of the URLs of the association, so it doesn't change when the association is renamed.
    #[Column(type: 'slug', length: Slug::MAX_LENGTH, unique: true)]
    public private(set) Slug $slug;

    #[Column(type: 'rna', length: 10, unique: true, nullable: true)]
    public private(set) ?Rna $rna;

    #[Column(type: 'siret', length: 14, unique: true, nullable: true)]
    public private(set) ?Siret $siret;

    /** The prepaid tokens of the chatbot, in millions, with no period. 0 turns the chatbot off (ADR 0024). */
    #[Column(options: ['default' => 0])]
    public private(set) int $chatTokenQuota = 0;

    /** Null when the association is active. The members of a deactivated association can't use Bosco (ADR 0035). */
    #[Column(type: 'datetime_immutable', nullable: true)]
    public private(set) ?\DateTimeImmutable $deactivatedAt = null;

    private function __construct(string $name, Slug $slug, ?Rna $rna, ?Siret $siret)
    {
        $this->id = AssociationId::create();
        $this->name = $name;
        $this->slug = $slug;
        $this->rna = $rna;
        $this->siret = $siret;
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    /**
     * @param Slug|null $slug the slug that the super admin chose, or null to generate it from the name
     */
    public static function register(
        string $name,
        SlugGenerator $slugGenerator,
        ?Rna $rna = null,
        ?Siret $siret = null,
        ?Slug $slug = null,
    ): self {
        $name = self::validName($name);

        return new self($name, $slug ?? $slugGenerator->generate($name), $rna, $siret);
    }

    public function rename(string $name): void
    {
        $this->name = self::validName($name);
        $this->touch();
    }

    public function changeLegalIdentifiers(?Rna $rna, ?Siret $siret): void
    {
        $this->rna = $rna;
        $this->siret = $siret;
        $this->touch();
    }

    /**
     * Keeps every data of the association. A second call keeps the first date.
     */
    public function deactivate(): void
    {
        if (null !== $this->deactivatedAt) {
            return;
        }

        $this->deactivatedAt = Clock::get()->now();
        $this->touch();
    }

    public function reactivate(): void
    {
        if (null === $this->deactivatedAt) {
            return;
        }

        $this->deactivatedAt = null;
        $this->touch();
    }

    public function isActive(): bool
    {
        return null === $this->deactivatedAt;
    }

    /**
     * @param int $millions of tokens, counted from the first message of the association: a super admin raises it to add tokens
     */
    public function changeChatTokenQuota(int $millions): void
    {
        if ($millions < 0) {
            throw AssociationException::negativeChatTokenQuota();
        }

        $this->chatTokenQuota = $millions;
        $this->touch();
    }

    public function chatTokenLimit(): int
    {
        return $this->chatTokenQuota * self::TOKENS_PER_QUOTA_UNIT;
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
