<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Slug;

use App\Domain\Repository\AssociationRepository;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Slug\AsciiSlugGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[CoversClass(AsciiSlugGenerator::class)]
final class AsciiSlugGeneratorTest extends TestCase
{
    private AsciiSlugGenerator $generator;

    /** @var list<string> */
    private array $usedSlugs = [];

    protected function setUp(): void
    {
        $associationRepository = self::createStub(AssociationRepository::class);
        $associationRepository->method('slugExists')->willReturnCallback(fn (Slug $slug): bool => \in_array($slug->value, $this->usedSlugs, true));
        $this->generator = new AsciiSlugGenerator($associationRepository, new AsciiSlugger());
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
        $this->usedSlugs = ['club', 'club-2'];

        self::assertSame('club-3', $this->generator->generate('Club')->value);
    }

    public function testItAddsASuffixToAReservedSlug(): void
    {
        self::assertSame('aide-2', $this->generator->generate('Aide')->value);
        self::assertSame('contact-2', $this->generator->generate('Contact')->value);
        self::assertSame('aide-a-domicile', $this->generator->generate('Aide à domicile')->value);
    }

    public function testItTruncatesALongName(): void
    {
        $slug = $this->generator->generate(str_repeat('voile ', 40));

        self::assertLessThanOrEqual(Slug::MAX_LENGTH - 10, \strlen($slug->value));
        self::assertStringEndsNotWith('-', $slug->value);
    }

    public function testANameWithoutLettersGetsADefaultSlug(): void
    {
        self::assertSame('association', $this->generator->generate('***')->value);
        $this->usedSlugs = ['association'];
        self::assertSame('association-2', $this->generator->generate('!')->value);
    }
}
