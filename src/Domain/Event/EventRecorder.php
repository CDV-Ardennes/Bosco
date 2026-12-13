<?php
declare(strict_types=1);

namespace App\Domain\Event;

/**
 * Implements RecordsEvents. The property is not mapped, so Doctrine doesn't store it.
 */
trait EventRecorder
{
    /** @var list<DomainEvent> */
    private array $recordedEvents = [];

    public function releaseEvents(): array
    {
        $events = $this->recordedEvents;
        $this->recordedEvents = [];

        return $events;
    }

    private function record(DomainEvent $event): void
    {
        $this->recordedEvents[] = $event;
    }
}
