<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Dashboard;

use App\Domain\Model\Association;
use App\Domain\Model\ProcessingMode;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class DashboardTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheHomePageRedirectsAMemberToTheDashboardOfTheirAssociation(): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));

        $this->client->request('GET', '/');

        self::assertResponseRedirects('/club-de-voile/tableau-de-bord');
    }

    public function testItShowsTheAssociationAndQuickLinks(): void
    {
        self::mockTime('2026-12-11 09:00:00');
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association, 'firstName' => 'Jeanne']));

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertResponseIsSuccessful();
        self::assertPageTitleSame('Tableau de bord | Club de voile');
        self::assertSelectorTextSame('h1', 'Club de voile');
        self::assertSelectorTextContains('main', 'Bonjour Jeanne.');
        self::assertSelectorTextContains('.page-header__context', 'Vendredi 11 décembre');
        self::assertSame(
            ['/club-de-voile/categories'],
            $crawler->filter('.quick-links a')->each(static fn ($link): ?string => $link->attr('href')),
        );
    }

    public function testItShowsEachCategoryOfTheAssociationWithItsProcessingMode(): void
    {
        CategoryFactory::createOne(['association' => $this->association, 'name' => 'Optimist', 'processingMode' => ProcessingMode::Pooled]);
        CategoryFactory::createOne(['association' => $this->association, 'name' => 'Minibus', 'processingMode' => ProcessingMode::Individual]);
        CategoryFactory::createOne(['association' => AssociationFactory::createOne(), 'name' => 'Skis']);
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertSame(
            [['1', 'Minibus', 'Pièce unique', '/club-de-voile/categories/'], ['2', 'Optimist', 'Unités identifiées', '/club-de-voile/categories/']],
            $crawler->filter('.category-bibs .bib')->each(static fn ($bib): array => [
                $bib->filter('.bib__number')->text(),
                $bib->filter('.bib__title')->text(),
                $bib->filter('.bib__band')->text(),
                substr((string) $bib->filter('a')->attr('href'), 0, 26),
            ]),
        );
    }

    public function testItInvitesToCreateTheFirstCategory(): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertSelectorTextContains('.category-bibs', 'Aucune catégorie pour le moment.');
        self::assertSame('/club-de-voile/categories/new', $crawler->filter('.category-bibs a')->attr('href'));
    }

    public function testItShowsTheNumberOfMembers(): void
    {
        UserFactory::createMany(2, ['association' => $this->association]);
        UserFactory::createOne(['association' => AssociationFactory::createOne()]);
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));

        $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertSelectorTextSame('.member-count .results__value', '3');
        self::assertSelectorTextContains('.member-count', 'Membres');
    }
}
