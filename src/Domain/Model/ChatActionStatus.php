<?php
declare(strict_types=1);

namespace App\Domain\Model;

/**
 * The state of a write that the chatbot asked for and that waits for the user (ADR 0024).
 */
enum ChatActionStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
}
