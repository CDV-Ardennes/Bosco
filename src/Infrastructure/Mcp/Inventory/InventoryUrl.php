<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Inventory;

use App\Domain\Model\Inventory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The URL of the page of a session, where an admin closes it (ADR 0021). It is on the main host, not on the host of the
 * request: the chatbot calls the MCP server on an internal host.
 */
final readonly class InventoryUrl
{
    public function __construct(
        private UrlGeneratorInterface $urls,
        #[Autowire(env: 'DEFAULT_URI')]
        private string $defaultUri,
    ) {
    }

    public function of(Inventory $inventory): string
    {
        return rtrim($this->defaultUri, '/').$this->urls->generate('inventory_show', [
            'slug' => $inventory->association->slug->value,
            'id' => (string) $inventory->equipment->id,
            'inventoryId' => (string) $inventory->id,
        ]);
    }
}
