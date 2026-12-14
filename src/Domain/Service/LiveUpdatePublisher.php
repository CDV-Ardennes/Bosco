<?php
declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\InventorySheetId;
use App\Domain\ValueObject\Id\NotificationId;

/**
 * Tells the open pages of an association that some data changed (ADR 0022). An update carries a type and ids only:
 * the page fetches its data again. A failure is logged and never thrown.
 */
interface LiveUpdatePublisher
{
    public const string NOTIFICATION_CREATED = 'notification.created';
    public const string NOTIFICATION_READ = 'notification.read';
    public const string NOTIFICATION_ALL_READ = 'notification.all_read';

    /**
     * @param string $type the action of the lifecycle event (ADR 0013), such as "inventory_sheet.changed"
     */
    public function inventoryChanged(AssociationId $associationId, InventoryId $inventoryId, string $type, ?InventorySheetId $sheetId = null): void;

    /**
     * @param self::NOTIFICATION_* $type
     */
    public function notificationsChanged(AssociationId $associationId, string $type, ?NotificationId $notificationId = null): void;
}
