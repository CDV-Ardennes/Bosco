<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class CategoryCreated extends LifecycleEvent
{
    public function action(): string
    {
        return 'category.created';
    }
}
