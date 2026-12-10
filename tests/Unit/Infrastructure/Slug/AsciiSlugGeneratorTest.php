<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Slug;

use App\Domain\Model\Association;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Slug\AsciiSlugGenerator;
use App\Tests\Double\InMemoryAssociationRepository;
use App\Tests\Double\StubSlugGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[CoversClass(AsciiSlugGenerator::class)]
final class AsciiSlugGeneratorTest extends TestCase
{
    private InMemoryAssociationRepository $associations;
    private AsciiSlugGenerator $generator;

    protected function setUp(): void
    {
        $this->associations = new InMemoryAssociationRepository();
        $this->generator = new AsciiSlugGenerator($this->associations, new AsciiSlugger());
    }

    #[TestWith(['Club de voile', 'club-de-voile'])]
    #[TestWith(["Société nautique d'Évian", 'societe-nautique-d-evian'])]
    #[TestWith(['  USC  Charleville-Mézières ! ', 'usc-charleville-mezieres'])]
    public function testItBuildsALowercaseAsciiSlug(string $name, string $expected): void
    {
        self::assertSame($expected, $this->generator->generate($name)->value);
    }

    public function testItAddsASuffixWhenTheSlugIsUsed(): void
    {
        $this->associations->save(Association::register('Club', new StubSlugGenerator('club')));
        $this->associations->save(Association::register('Club', new StubSlugGenerator('club-2')));

        self::assertSame('club-3', $this->generator->generate('Club')->value);
    }

    public function testItTruncatesALongName(): void
    {
        $slug = $this->generator->generate(str_repeat('voile ', 40));

        self::assertLessThanOrEqual(Slug::MAX_LENGTH - 10, \strlen($slug->value));
        self::assertStringEndsNotWith('-', $slug->value);
    }
}
