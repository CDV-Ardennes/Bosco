<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Category;

use ApiPlatform\Metadata\McpTool;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'add_category_attributes',
    description: 'Adds custom attributes at the end of the attributes of a category (association admins only), each with a name that the category doesn\'t have and a type. It never renames, removes or retypes an attribute: this stays in the web pages. Returns the category.',
    annotations: ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false],
    security: 'is_granted("'.AssociationVoter::ADMIN.'", user.association)',
    input: AddCategoryAttributesInput::class,
    processor: AddCategoryAttributesProcessor::class,
)]
final readonly class AddCategoryAttributes
{
    public function __construct(public CategoryView $category)
    {
    }
}
