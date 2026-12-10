<?php
declare(strict_types=1);

namespace App\Tests\Double;

use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Slug;

final class StubSlugGenerator implements SlugGenerator
{
    /** @var list<string> */
    public private(set) array $names = [];

    public function __construct(private readonly string $slug = 'stub')
    {
    }

    public function generate(string $name): Slug
    {
        $this->names[] = $name;

        return new Slug($this->slug);
    }
}
