<?php
declare(strict_types=1);

namespace App\Infrastructure\Mercure;

use App\Domain\Event\InventoryChanged;
use App\Domain\Event\InventoryCreated;
use App\Domain\Event\InventorySheetChanged;
use App\Domain\Event\InventorySheetCreated;
use App\Domain\Event\InventorySheetDeleted;
use App\Domain\Service\LiveUpdatePublisher;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\InventorySheetId;
use App\Infrastructure\Doctrine\AfterCommit\AfterCommitQueue;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Publishes a change of an inventory session or of its sheets after the commit (ADR 0022), so that a subscriber never
 * fetches data that isn't saved yet. The lifecycle events of ADR 0013 cover every use case: the pages, the MCP tools,
 * the worker and the console.
 */
#[AsEventListener]
final readonly class PublishInventoryUpdates
{
    public function __construct(
        private AfterCommitQueue $afterCommitQueue,
        private LiveUpdatePublisher $liveUpdatePublisher,
    ) {
    }

    public function __invoke(InventoryCreated|InventoryChanged|InventorySheetCreated|InventorySheetChanged|InventorySheetDeleted $event): void
    {
        $association = $event->association ?? throw new \LogicException('An inventory belongs to an association.');
        $associationId = $association->id;
        $ofSession = $event instanceof InventoryCreated || $event instanceof InventoryChanged;
        $inventoryId = new InventoryId($ofSession ? $event->targetId : $event->parentId ?? throw new \LogicException('A sheet event carries the id of its inventory.'));
        $sheetId = $ofSession ? null : new InventorySheetId($event->targetId);
        $type = $event->action();

        $this->afterCommitQueue->defer(fn () => $this->liveUpdatePublisher->inventoryChanged($associationId, $inventoryId, $type, $sheetId));
    }
}
