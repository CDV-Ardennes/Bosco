<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Category;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Inventory\CreateCategory as CreateCategoryUseCase;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\InvalidToolInput;

/**
 * @implements ProcessorInterface<CreateCategoryInput, CreateCategory>
 */
final readonly class CreateCategoryProcessor implements ProcessorInterface
{
    public function __construct(
        private CreateCategoryUseCase $createCategory,
        private CategoryRepository $categoryRepository,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): CreateCategory
    {
        $associationId = $this->currentMember->association()->id;
        // The rule of the category form (ADR 0009).
        if ($this->categoryRepository->nameExists($associationId, $data->name)) {
            throw new InvalidToolInput(\sprintf('The association already has a category named "%s".', trim($data->name)));
        }

        /** @var list<array{name: string, type: string}> $attributes see CreateCategoryInput::$attributes */
        $attributes = $data->attributes ?? [];
        $category = ($this->createCategory)($associationId, $data->name, ProcessingMode::from($data->processingMode), $data->description, AttributeDefinitionInput::definitions($attributes));

        return new CreateCategory(CategoryView::fromCategory($category));
    }
}
