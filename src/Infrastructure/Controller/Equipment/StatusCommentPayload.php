<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

/**
 * The body of a transition form: the status comment of the dialog of _transitions.html.twig, empty when JavaScript
 * didn't open it.
 */
final class StatusCommentPayload
{
    public ?string $statusComment = null;
}
