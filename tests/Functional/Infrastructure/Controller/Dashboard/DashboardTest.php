<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Dashboard;

use App\Domain\Model\Association;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DashboardTest extends WebTestCase
{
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
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association, 'firstName' => 'Jeanne']));

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertResponseIsSuccessful();
        self::assertPageTitleSame('Tableau de bord | Club de voile');
        self::assertSelectorTextSame('h1', 'Club de voile');
        self::assertSelectorTextContains('main', 'Bonjour Jeanne.');
        self::assertSame(
            ['/club-de-voile/categories'],
            $crawler->filter('.quick-links a')->each(static fn ($link): ?string => $link->attr('href')),
        );
    }
}
