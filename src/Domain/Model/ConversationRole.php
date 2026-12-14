<?php
declare(strict_types=1);

namespace App\Domain\Model;

enum ConversationRole: string
{
    case User = 'user';
    case Assistant = 'assistant';
    /** The result of a tool call of the assistant. */
    case Tool = 'tool';
}
