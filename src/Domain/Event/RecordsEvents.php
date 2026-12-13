<?php
declare(strict_types=1);

namespace App\Domain\Event;

/**
 * An aggregate root that records domain events. The infrastructure releases them when the aggregate is saved.
 */
interface RecordsEvents
{
    /**
     * Returns the recorded events, in the order of recording, and forgets them.
     *
     * @return list<DomainEvent>
     */
    public function releaseEvents(): array;
}
