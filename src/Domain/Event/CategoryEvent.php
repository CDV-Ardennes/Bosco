<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Association;
use App\Domain\Model\Category;

abstract readonly class CategoryEvent implements DomainEvent
{
    public function __construct(public Category $category)
    {
    }

    public function association(): ?Association
    {
        return $this->category->association;
    }

    public function targetType(): string
    {
        return 'category';
    }

    public function targetId(): string
    {
        return (string) $this->category->id;
    }
}
