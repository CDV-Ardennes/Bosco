<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Site;

use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The pages of the public site (ADR 0033): open to anyone, logged in or not.
 */
final class SiteTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    #[TestWith(['/', 'Bosco | La gestion du matériel des associations', 'La gestion du matériel de votre association, pour les bénévoles qui s’en occupent.'])]
    #[TestWith(['/fonctionnalites', 'Fonctionnalités | Bosco', 'Fonctionnalités'])]
    #[TestWith(['/tarifs', 'Tarifs | Bosco', 'Tarifs'])]
    public function testAVisitorOpensThePageAndMovesWithTheHeader(string $path, string $title, string $heading): void
    {
        $crawler = $this->client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertPageTitleSame($title);
        self::assertSelectorTextSame('h1', $heading);
        self::assertNotEmpty($crawler->filter('meta[name="description"]')->attr('content'));
        $header = $crawler->filter('.public-page__header');
        self::assertSame('/', $header->selectLink('Bosco.')->attr('href'));
        self::assertSame('/fonctionnalites', $header->selectLink('Fonctionnalités')->attr('href'));
        self::assertSame('/tarifs', $header->selectLink('Tarifs')->attr('href'));
        self::assertSame('/aide', $header->selectLink('Aide')->attr('href'));
        self::assertSame('/login', $header->selectLink('Se connecter')->attr('href'));
        self::assertCount(0, $header->selectLink('Mon espace'));
        $footer = $crawler->filter('footer');
        self::assertSame('/contact', $footer->selectLink('Contact')->attr('href'));
        self::assertSame('https://github.com/CDV-Ardennes/Bosco', $footer->selectLink('Code source')->attr('href'));
        self::assertCount(1, $footer->filter('.publisher'));
    }

    #[TestWith(['/'])]
    #[TestWith(['/fonctionnalites'])]
    #[TestWith(['/tarifs'])]
    public function testALoggedInUserGoesToTheirDashboardFromTheHeader(string $path): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne(['name' => 'Club de voile'])]));

        $crawler = $this->client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.public-page__header')->selectLink('Se connecter'));
        $this->client->click($crawler->filter('.public-page__header')->selectLink('Mon espace')->link());
        self::assertResponseRedirects('/club-de-voile/tableau-de-bord');
    }

    public function testTheLandingPageLeadsToTheContactFormAndToTheFeatures(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertSame('/contact?sujet=inscription', $crawler->filter('.site-hero')->selectLink('Inscrire mon association')->attr('href'));
        self::assertSame('/fonctionnalites#signalements', $crawler->selectLink('Signalements depuis un téléphone')->attr('href'));
        self::assertSelectorTextContains('.site-facts', 'Gratuit pour les associations à but non lucratif');
        self::assertSelectorTextContains('.site-facts', 'AGPL-3.0-or-later');
        self::assertSelectorTextContains('.site-facts', 'CDV Voile Ardennes');
    }

    public function testTheFeaturesPageShowsAScreenshotOfEachFeatureInBothThemes(): void
    {
        $crawler = $this->client->request('GET', '/fonctionnalites');

        $ids = $crawler->filter('.site-feature')->each(static fn (Crawler $section): string => (string) $section->attr('id'));
        self::assertCount(10, $ids);
        foreach ($ids as $id) {
            self::assertCount(1, $crawler->filter('.site-index a[href="#'.$id.'"]'));
            $images = $crawler->filter('#'.$id.' img');
            self::assertCount(2, $images, $id);
            self::assertCount(1, $crawler->filter('#'.$id.' .screenshot--light img'));
            self::assertCount(1, $crawler->filter('#'.$id.' .screenshot--dark img'));
            self::assertNotEmpty($images->attr('alt'));
            if ('livret' === $id) {
                self::assertStringContainsString('-light-desktop', (string) $images->attr('src'), 'The inventory book is a PDF, the same on every screen.');
                continue;
            }
            self::assertStringContainsString('-light-phone', (string) $images->attr('src'));
            self::assertStringContainsString('-light-desktop', (string) $crawler->filter('#'.$id.' .screenshot--light source')->attr('srcset'));
        }
        self::assertSelectorTextContains('#assistant', 'Option payante, bientôt disponible.');
        self::assertSelectorTextNotContains('main', 'Réservation');
    }

    public function testThePricingPageSaysWhatIsFreeAndWhatIsPaid(): void
    {
        $crawler = $this->client->request('GET', '/tarifs');

        self::assertSelectorTextSame('.site-price h2', 'Gratuit, pour toujours');
        self::assertSelectorTextContains('.site-price', 'Pour les associations à but non lucratif.');
        self::assertSelectorTextContains('.site-price', 'Toutes les fonctionnalités sont incluses, sauf l’assistant.');
        self::assertSelectorTextContains('#assistant', 'Option payante, bientôt disponible.');
        self::assertStringStartsWith('/contact', (string) $crawler->filter('#assistant')->selectLink('Nous contacter')->attr('href'));
        self::assertSame('https://github.com/sponsors/yohang', $crawler->selectLink('GitHub Sponsors')->attr('href'));
        self::assertSame('https://www.helloasso.com/associations/comite-departemental-de-voile-des-ardennes/formulaires/2', $crawler->selectLink('HelloAsso de CDV Voile Ardennes')->attr('href'));
    }
}
