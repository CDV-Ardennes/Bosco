<?php
declare(strict_types=1);

namespace App\Infrastructure\Mercure;

use App\Domain\Service\LiveUpdatePublisher;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\InventorySheetId;
use App\Domain\ValueObject\Id\NotificationId;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Publishes private updates to the hub over HTTP, so that the web process, the worker and the console can publish
 * (ADR 0022). The publication is synchronous. A failure is logged and never thrown: the change of the use case is
 * already saved, and the other users see it at their next page load.
 */
#[AsAlias(LiveUpdatePublisher::class)]
final readonly class MercureLiveUpdatePublisher implements LiveUpdatePublisher
{
    public function __construct(
        private HubInterface $hub,
        private Topics $topics,
        private LoggerInterface $logger,
    ) {
    }

    public function inventoryChanged(AssociationId $associationId, InventoryId $inventoryId, string $type, ?InventorySheetId $sheetId = null): void
    {
        $this->publish(
            [$this->topics->inventory($associationId, $inventoryId), $this->topics->inventories($associationId)],
            ['type' => $type, 'association' => (string) $associationId, 'inventory' => (string) $inventoryId, 'sheet' => $sheetId ? (string) $sheetId : null],
        );
    }

    public function notificationsChanged(AssociationId $associationId, string $type, ?NotificationId $notificationId = null): void
    {
        $this->publish(
            [$this->topics->notifications($associationId)],
            ['type' => $type, 'association' => (string) $associationId, 'notification' => $notificationId ? (string) $notificationId : null],
        );
    }

    /**
     * @param list<string>               $topics
     * @param array<string, string|null> $data   a type and ids: no text, no personal data, no HTML
     */
    private function publish(array $topics, array $data): void
    {
        try {
            $this->hub->publish(new Update($topics, json_encode(array_filter($data), \JSON_THROW_ON_ERROR), private: true));
        } catch (\Throwable $e) {
            // The exception object is not logged: its trace holds the arguments of the calls, and so the token.
            $this->logger->error('The live update "{type}" cannot be published: {error}', [
                'type' => $data['type'],
                'topics' => $topics,
                'error' => $e::class.': '.$e->getMessage(),
            ]);
        }
    }
}
