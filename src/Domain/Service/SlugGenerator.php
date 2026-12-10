<?php
declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\ValueObject\Slug;

interface SlugGenerator
{
    /**
     * Returns a slug built from the name that no association uses yet.
     */
    public function generate(string $name): Slug;
}
