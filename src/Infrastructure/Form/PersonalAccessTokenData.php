<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\PersonalAccessToken;
use Symfony\Component\Validator\Constraints as Assert;

final class PersonalAccessTokenData
{
    public const string NEVER = 'never';
    /** The lifetimes that the form offers, in days, and NEVER (ADR 0021). */
    public const array LIFETIMES = ['30', '90', '365', self::NEVER];

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: PersonalAccessToken::LABEL_MAX_LENGTH, normalizer: 'trim')]
    public ?string $label = null;

    #[Assert\NotNull]
    #[Assert\Choice(choices: self::LIFETIMES)]
    public ?string $lifetime = '90';

    public function expiresAt(\DateTimeImmutable $now): ?\DateTimeImmutable
    {
        return null === $this->lifetime || self::NEVER === $this->lifetime ? null : $now->modify(\sprintf('+%d days', (int) $this->lifetime));
    }
}
