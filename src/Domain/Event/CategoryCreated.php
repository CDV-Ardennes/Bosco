<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Category;

final readonly class CategoryCreated extends CategoryEvent
{
    /** @var array<string, mixed> */
    private array $values;

    public function __construct(Category $category)
    {
        parent::__construct($category);
        // The values at the time of the change, not at the time of the save.
        $this->values = [
            'name' => $this->category->name,
            'processing_mode' => $this->category->processingMode->value,
            'description' => $this->category->description,
        ];
    }

    public function action(): string
    {
        return 'category.created';
    }

    public function changes(): array
    {
        return $this->values;
    }
}
