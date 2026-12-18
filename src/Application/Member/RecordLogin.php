<?php
declare(strict_types=1);

namespace App\Application\Member;

use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use Psr\Clock\ClockInterface;

/**
 * Records a login with Coupée: the names of the Coupée account and the date (ADR 0034).
 */
final readonly class RecordLogin
{
    public function __construct(
        private UserRepository $userRepository,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(User $user, ?string $givenName, ?string $familyName): void
    {
        $user->recordLogin($givenName, $familyName, $this->clock->now());
        $this->userRepository->save($user);
    }
}
