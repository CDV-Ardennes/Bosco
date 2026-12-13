<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Category;

final readonly class CategoryRenamed extends CategoryEvent
{
    public function __construct(Category $category, public string $name)
    {
        parent::__construct($category);
    }

    public function action(): string
    {
        return 'category.renamed';
    }

    public function changes(): array
    {
        return ['name' => $this->name];
    }
}
