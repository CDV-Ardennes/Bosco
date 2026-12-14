<?php
declare(strict_types=1);

namespace App\Application\Chat;

enum ChatUnavailableReason: string
{
    case NotConfigured = 'not_configured';
    case NoQuota = 'no_quota';
    case QuotaReached = 'quota_reached';
}
