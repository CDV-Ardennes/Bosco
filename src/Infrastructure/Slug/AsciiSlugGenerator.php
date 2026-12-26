<?php
declare(strict_types=1);

namespace App\Infrastructure\Slug;

use App\Domain\Repository\AssociationRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Slug;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\String\Slugger\SluggerInterface;

#[AsAlias(SlugGenerator::class)]
final readonly class AsciiSlugGenerator implements SlugGenerator
{
    // "/aide/{section}" (the help pages) hides the pages "/{slug}/..." of an association with this slug.
    private const array RESERVED = ['aide'];

    public function __construct(
        private AssociationRepository $associationRepository,
        private SluggerInterface $slugger,
    ) {
    }

    public function generate(string $name): Slug
    {
        // Leave room for the "-N" suffix added when the slug is already used.
        $base = $this->slugger->slug($name)->lower()->truncate(Slug::MAX_LENGTH - 10)->trimEnd('-')->toString();
        $slug = new Slug($base);

        for ($suffix = 2; \in_array($slug->value, self::RESERVED, true) || $this->associationRepository->slugExists($slug); ++$suffix) {
            $slug = new Slug($base.'-'.$suffix);
        }

        return $slug;
    }
}
