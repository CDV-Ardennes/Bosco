<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;

final readonly class CategoryProcessingModeChanged extends CategoryEvent
{
    public function __construct(Category $category, public ProcessingMode $processingMode)
    {
        parent::__construct($category);
    }

    public function action(): string
    {
        return 'category.processing_mode_changed';
    }

    public function changes(): array
    {
        return ['processing_mode' => $this->processingMode->value];
    }
}
