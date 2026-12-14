<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The chatbot quota of an association, in millions of tokens (ADR 0024).
 */
final class ChatQuotaData
{
    #[Assert\NotNull]
    #[Assert\PositiveOrZero]
    public ?int $quota = null;
}
