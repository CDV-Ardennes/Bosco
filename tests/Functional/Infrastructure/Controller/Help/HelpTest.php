<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Help;

use App\Infrastructure\Help\HelpSection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The help pages: open to anyone, without an account.
 */
final class HelpTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function testTheIndexListsEverySection(): void
    {
        $crawler = $this->client->request('GET', '/aide');

        self::assertResponseIsSuccessful();
        self::assertPageTitleSame('Aide | Bosco');
        self::assertSame('page', $crawler->filter('.site-header__nav')->selectLink('Aide')->attr('aria-current'));
        self::assertSame(
            array_map(static fn (HelpSection $section): string => '/aide/'.$section->value, HelpSection::cases()),
            $crawler->filter('main .site-features a')->each(static fn (Crawler $link): string => (string) $link->attr('href')),
        );
        $this->assertNoMissingTranslation();
    }

    #[DataProvider('sections')]
    public function testAVisitorReadsASection(HelpSection $section): void
    {
        $crawler = $this->client->request('GET', '/aide/'.$section->value);

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'h1');
        self::assertGreaterThan(0, $crawler->filter('.help-steps li')->count());
        self::assertSame($section->isForAdmins(), str_contains($crawler->filter('.site-intro')->text(), 'Réservé aux administrateurs'));
        self::assertSame($section->isPaid(), str_contains($crawler->filter('.site-intro')->text(), 'Option payante'));
        self::assertCount(\count(HelpSection::cases()) - 1, $crawler->filter('.site-index a'));
        $this->assertNoMissingTranslation();
    }

    /**
     * @return iterable<string, array{HelpSection}>
     */
    public static function sections(): iterable
    {
        foreach (HelpSection::cases() as $section) {
            yield $section->value => [$section];
        }
    }

    #[TestWith(['/aide/inconnu'])]
    #[TestWith(['/aide/categories'])]
    public function testAnUnknownSectionIsNotFound(string $path): void
    {
        $this->client->request('GET', $path);

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * A missing translation shows its key, such as "section.materiel.category.steps.5".
     */
    private function assertNoMissingTranslation(): void
    {
        self::assertDoesNotMatchRegularExpression('/(section|site|help)\.[a-z-]+[._]/', $this->client->getCrawler()->filter('body')->text());
        self::assertSelectorNotExists('img[alt^="section."]');
    }
}
