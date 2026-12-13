<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\User;

/**
 * A domain event with the context of its recording: the user who made the change, null for a console command,
 * a fixture or a worker, and the time of the save.
 */
final readonly class RecordedEvent
{
    public function __construct(
        public DomainEvent $event,
        public ?User $actor,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
