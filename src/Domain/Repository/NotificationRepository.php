<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\NotificationException;
use App\Domain\Model\Notification;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\NotificationId;
use Pagerfanta\PagerfantaInterface;

interface NotificationRepository
{
    /**
     * @throws NotificationException when the notification does not exist or belongs to another association
     */
    public function get(AssociationId $associationId, NotificationId $id): Notification;

    /**
     * One page of the notifications of the association, the most recent first.
     *
     * @return PagerfantaInterface<Notification>
     */
    public function paginateByAssociation(AssociationId $associationId, int $page, int $maxPerPage): PagerfantaInterface;

    public function countUnread(AssociationId $associationId): int;

    /**
     * Marks every unread notification of the association as read at the given time, in one query.
     */
    public function markAllAsRead(AssociationId $associationId, \DateTimeImmutable $readAt): void;

    public function save(Notification $notification): void;
}
