<?php
declare(strict_types=1);

namespace App\Application\Notification;

use App\Domain\Model\Association;
use App\Domain\Model\Inventory;
use App\Domain\Model\InventorySheet;
use App\Domain\Notification\AssociationNotificationPayload;

/**
 * A volunteer saved a new draft sheet in an inventory session (ADR 0014), which an admin may review and validate.
 * The action leads to the session, because the draft can be validated or deleted before an admin opens it.
 */
final readonly class NewDraftInventorySheetNotification implements AssociationNotificationPayload
{
    /**
     * @param array<string, string> $parameters
     * @param array<string, string> $actionParams
     */
    private function __construct(
        private Association $association,
        private string $descriptionKey,
        private array $parameters,
        private array $actionParams,
    ) {
    }

    public static function fromSheet(Inventory $inventory, InventorySheet $sheet): self
    {
        $parameters = [
            '%equipment%' => $inventory->equipment->name,
            '%author%' => null === $sheet->actor ? '' : $sheet->actor->firstName.' '.$sheet->actor->lastName,
        ];
        if (null !== $sheet->unit) {
            $parameters['%unit%'] = $sheet->unit->label;
        }

        return new self(
            $inventory->association,
            null === $sheet->unit ? 'notification.new_draft_inventory_sheet.description' : 'notification.new_draft_inventory_sheet.description_unit',
            $parameters,
            ['id' => (string) $inventory->equipment->id, 'inventoryId' => (string) $inventory->id],
        );
    }

    public function association(): Association
    {
        return $this->association;
    }

    public function titleKey(): string
    {
        return 'notification.new_draft_inventory_sheet.title';
    }

    public function descriptionKey(): string
    {
        return $this->descriptionKey;
    }

    public function parameters(): array
    {
        return $this->parameters;
    }

    public function actionRoute(): string
    {
        return 'inventory_show';
    }

    public function actionParams(): array
    {
        return $this->actionParams;
    }

    public function shouldSendEmail(): bool
    {
        return false;
    }
}
