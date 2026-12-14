<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Category;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Domain\Repository\CategoryRepository;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\NoInput;

/**
 * @implements ProcessorInterface<NoInput, ListCategories>
 */
final readonly class ListCategoriesProcessor implements ProcessorInterface
{
    public function __construct(
        private CategoryRepository $categoryRepository,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ListCategories
    {
        return new ListCategories(array_map(
            CategoryView::fromCategory(...),
            $this->categoryRepository->listByAssociation($this->currentMember->association()->id),
        ));
    }
}
