<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Category;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Inventory\AddCategoryAttributes as AddCategoryAttributesUseCase;
use App\Domain\ValueObject\Id\CategoryId;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\InvalidToolInput;

/**
 * @implements ProcessorInterface<AddCategoryAttributesInput, AddCategoryAttributes>
 */
final readonly class AddCategoryAttributesProcessor implements ProcessorInterface
{
    public function __construct(
        private AddCategoryAttributesUseCase $addCategoryAttributes,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AddCategoryAttributes
    {
        /** @var list<array{name: string, type: string}> $attributes see AddCategoryAttributesInput::$attributes */
        $attributes = $data->attributes;
        if ([] === $attributes) {
            throw new InvalidToolInput('Give at least one attribute.');
        }

        $category = ($this->addCategoryAttributes)(
            $this->currentMember->association()->id,
            new CategoryId($data->categoryId),
            AttributeDefinitionInput::definitions($attributes),
        );

        return new AddCategoryAttributes(CategoryView::fromCategory($category));
    }
}
