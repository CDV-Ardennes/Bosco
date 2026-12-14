<?php
declare(strict_types=1);

namespace App\Domain\Model;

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
class Association
{
    /** The chatbot quota is a number of millions of tokens (ADR 0024). */
    public const int TOKENS_PER_QUOTA_UNIT = 1_000_000;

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

    /** The prepaid tokens of the chatbot, in millions, with no period. 0 turns the chatbot off (ADR 0024). */
    #[Column(options: ['default' => 0])]
    public private(set) int $chatTokenQuota = 0;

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
        $this->name = self::validName($name);
        $this->touch();
    }

    public function changeLegalIdentifiers(?Rna $rna, ?Siret $siret): void
    {
        $this->rna = $rna;
        $this->siret = $siret;
        $this->touch();
    }

    public function changeHost(?Host $host): void
    {
        $this->host = $host;
        $this->touch();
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
