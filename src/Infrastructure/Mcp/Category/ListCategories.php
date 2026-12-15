<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Category;

use ApiPlatform\Metadata\McpTool;
use App\Infrastructure\Mcp\NoInput;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'list_categories',
    description: 'Lists the equipment categories of the association, with their processing mode: "quantity" (a counted quantity of items that are not identified), "pooled" (identified units, such as life jackets "M1", "M2") or "individual" (one unique item), and their custom attributes (name and type), whose values get_equipment returns.',
    annotations: ['readOnlyHint' => true],
    security: 'is_granted("'.AssociationVoter::MEMBER.'", user.association)',
    input: NoInput::class,
    processor: ListCategoriesProcessor::class,
)]
final readonly class ListCategories
{
    /**
     * @param list<CategoryView> $categories sorted by name
     */
    public function __construct(public array $categories)
    {
    }
}
