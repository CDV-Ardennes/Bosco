<?php
declare(strict_types=1);

namespace App\Application\Chat;

/**
 * The chatbot refuses a request: no key for the instance, no quota for the association, or a quota used up.
 */
final class ChatUnavailable extends \RuntimeException
{
    private function __construct(public readonly ChatUnavailableReason $reason)
    {
        parent::__construct(\sprintf('The chatbot is unavailable: %s.', $reason->value));
    }

    public static function because(ChatUnavailableReason $reason): self
    {
        return new self($reason);
    }
}
