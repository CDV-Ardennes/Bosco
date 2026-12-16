<?php
declare(strict_types=1);

namespace App\Domain\Model;

use Doctrine\ORM\Mapping\Column;
use Symfony\Component\Clock\Clock;

/**
 * The dates of the creation and of the last change of an entity (ADR 0004). The constructor sets both, and each change
 * calls touch().
 */
trait Timestamps
{
    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    private function touch(): void
    {
        $this->updatedAt = Clock::get()->now();
    }
}
