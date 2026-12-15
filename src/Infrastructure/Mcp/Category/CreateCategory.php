<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Category;

use ApiPlatform\Metadata\McpTool;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'create_category',
    description: 'Creates an equipment category (association admins only), with a name that no category of the association has, and its processing mode: "quantity" (a counted quantity of items that are not identified), "pooled" (identified units, such as life jackets "M1", "M2") or "individual" (one unique item). The processing mode can\'t change once the category has equipment. It can declare the custom attributes of the equipment, each with a type. Returns the new category.',
    annotations: ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false],
    security: 'is_granted("'.AssociationVoter::ADMIN.'", user.association)',
    input: CreateCategoryInput::class,
    processor: CreateCategoryProcessor::class,
)]
final readonly class CreateCategory
{
    public function __construct(public CategoryView $category)
    {
    }
}
