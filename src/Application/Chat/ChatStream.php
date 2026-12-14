<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Domain\Model\Conversation;

/**
 * Sends a turn of the chatbot to the browser of the user of the conversation, and to no one else (ADR 0024). A failure
 * is logged and never thrown: the answer is saved, and the panel shows it at its next load.
 */
interface ChatStream
{
    public function delta(Conversation $conversation, string $text): void;

    /**
     * The turn ended: the answer and the pending actions are saved.
     */
    public function done(Conversation $conversation): void;

    public function error(Conversation $conversation): void;
}
