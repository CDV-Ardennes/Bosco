<?php
declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\Model\User;

interface MemberMailer
{
    /**
     * Tells a new member, or a new super admin, that they have access to Bosco, and that they log in with their Coupée account.
     */
    public function sendWelcome(User $member): void;
}
