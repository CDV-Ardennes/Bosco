<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Notification\AssociationNotificationPayload;
use App\Domain\ValueObject\Id\NotificationId;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Clock\Clock;

/**
 * An event that the admins of an association should know about, with a link to the page where they act on it
 * (ADR 0020). The read state belongs to the association: when one admin reads it, it is read for all of them.
 */
#[Entity]
#[Table(name: 'notification')]
class Notification
{
    #[Id]
    #[Column(type: 'notification_id')]
    public private(set) NotificationId $id;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Association $association;

    /** A translation key of the "messages" domain. */
    #[Column(length: 100)]
    public private(set) string $title;

    /** A translation key of the "messages" domain. */
    #[Column(length: 100)]
    public private(set) string $description;

    /** @var array<string, string> the parameters of the title and of the description */
    #[Column(type: 'json', options: ['jsonb' => true])]
    public private(set) array $parameters;

    #[Column(length: 100)]
    public private(set) string $actionRoute;

    /** @var array<string, string> without the slug of the association */
    #[Column(type: 'json', options: ['jsonb' => true])]
    public private(set) array $actionParams;

    #[Column(type: 'datetime_immutable', nullable: true)]
    public private(set) ?\DateTimeImmutable $readAt = null;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    private function __construct(AssociationNotificationPayload $payload)
    {
        $this->id = NotificationId::create();
        $this->association = $payload->association();
        $this->title = $payload->titleKey();
        $this->description = $payload->descriptionKey();
        $this->parameters = $payload->parameters();
        $this->actionRoute = $payload->actionRoute();
        $this->actionParams = $payload->actionParams();
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    public static function notify(AssociationNotificationPayload $payload): self
    {
        return new self($payload);
    }

    public function isRead(): bool
    {
        return null !== $this->readAt;
    }

    /**
     * Keeps the first reading time when the notification is already read.
     */
    public function markAsRead(): void
    {
        if ($this->isRead()) {
            return;
        }

        $this->readAt = $this->updatedAt = Clock::get()->now();
    }
}
