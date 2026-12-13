<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Category;

final readonly class CategoryDescribed extends CategoryEvent
{
    public function __construct(Category $category, public ?string $description)
    {
        parent::__construct($category);
    }

    public function action(): string
    {
        return 'category.described';
    }

    public function changes(): array
    {
        return ['description' => $this->description];
    }
}
