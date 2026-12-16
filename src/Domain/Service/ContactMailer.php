<?php
declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\ValueObject\ContactMessage;

interface ContactMailer
{
    /**
     * Sends the message by email to the team of Bosco.
     */
    public function send(ContactMessage $message): void;
}
