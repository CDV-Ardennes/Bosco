<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Association;

/**
 * The deletion of an aggregate. A deletion has no domain method, so the infrastructure creates this event when it
 * deletes the aggregate (ADR 0013).
 */
final readonly class AggregateDeleted implements DomainEvent
{
    /**
     * @param string $label a short text that tells the reader what was deleted, such as a name or an email
     */
    public function __construct(
        private ?Association $association,
        private string $targetType,
        private string $targetId,
        private string $label,
    ) {
    }

    public function association(): ?Association
    {
        return $this->association;
    }

    public function action(): string
    {
        return $this->targetType.'.deleted';
    }

    public function targetType(): string
    {
        return $this->targetType;
    }

    public function targetId(): string
    {
        return $this->targetId;
    }

    public function changes(): array
    {
        return ['label' => $this->label];
    }
}
