<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\PersonalAccessTokenException;
use App\Domain\ValueObject\Id\PersonalAccessTokenId;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Clock\Clock;

/**
 * A secret that lets an MCP client act on behalf of a member, in the association of this member (ADR 0021). Only the
 * hash of the secret is stored: the secret is shown once, when the token is issued.
 */
#[Entity]
#[Table(name: 'personal_access_token')]
class PersonalAccessToken
{
    public const int LABEL_MAX_LENGTH = 100;

    #[Id]
    #[Column(type: 'personal_access_token_id')]
    public private(set) PersonalAccessTokenId $id;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Association $association;

    #[ManyToOne(targetEntity: User::class)]
    #[JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) User $user;

    #[Column(length: self::LABEL_MAX_LENGTH)]
    public private(set) string $label;

    /** The SHA-256 hash of the secret, in hexadecimal. */
    #[Column(length: 64, unique: true, options: ['fixed' => true])]
    public private(set) string $tokenHash;

    #[Column(type: 'datetime_immutable', nullable: true)]
    public private(set) ?\DateTimeImmutable $expiresAt;

    /** Written by PersonalAccessTokenRepository::markUsed(), outside the aggregate. */
    #[Column(type: 'datetime_immutable', nullable: true)]
    public private(set) ?\DateTimeImmutable $lastUsedAt = null;

    #[Column(type: 'datetime_immutable', nullable: true)]
    public private(set) ?\DateTimeImmutable $revokedAt = null;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    private function __construct(Association $association, User $user, string $label, string $tokenHash, ?\DateTimeImmutable $expiresAt)
    {
        $this->id = PersonalAccessTokenId::create();
        $this->association = $association;
        $this->user = $user;
        $this->label = $label;
        $this->tokenHash = $tokenHash;
        $this->expiresAt = $expiresAt;
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    /**
     * @param string $tokenHash the hash of the secret, see hash()
     */
    public static function issue(User $user, string $label, string $tokenHash, ?\DateTimeImmutable $expiresAt): self
    {
        if (null === $user->association) {
            throw PersonalAccessTokenException::userWithoutAssociation($user->id);
        }

        $label = trim($label);
        if ('' === $label) {
            throw PersonalAccessTokenException::emptyLabel();
        }
        if (mb_strlen($label) > self::LABEL_MAX_LENGTH) {
            throw PersonalAccessTokenException::labelTooLong(self::LABEL_MAX_LENGTH);
        }
        if (null !== $expiresAt && $expiresAt <= Clock::get()->now()) {
            throw PersonalAccessTokenException::expiryInThePast();
        }

        return new self($user->association, $user, $label, $tokenHash, $expiresAt);
    }

    /**
     * The secret has enough entropy to be stored with a fast hash, which also allows a lookup by hash.
     */
    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    public function revoke(): void
    {
        if (null !== $this->revokedAt) {
            throw PersonalAccessTokenException::alreadyRevoked($this->id);
        }

        $this->revokedAt = $this->updatedAt = Clock::get()->now();
    }

    public function isRevoked(): bool
    {
        return null !== $this->revokedAt;
    }

    public function isExpired(\DateTimeImmutable $now): bool
    {
        return null !== $this->expiresAt && $this->expiresAt <= $now;
    }

    public function isActive(\DateTimeImmutable $now): bool
    {
        return !$this->isRevoked() && !$this->isExpired($now);
    }
}
