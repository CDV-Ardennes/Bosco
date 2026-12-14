<?php
declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\Model\Notification;

interface NotificationMailer
{
    /**
     * Sends the notification by email to each admin of its association.
     */
    public function sendToAdmins(Notification $notification): void;
}
