<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Admin;

use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PlatformTest extends WebTestCase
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
        $this->client->loginUser(UserFactory::new()->superAdmin()->create(['firstName' => 'Super']));
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testMySpaceRedirectsASuperAdminToThePlatformDashboard(): void
    {
        $this->client->request('GET', '/tableau-de-bord');

        self::assertResponseRedirects('/admin');
    }

    public function testItShowsThePlatformDashboard(): void
    {
        $crawler = $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Administration de la plateforme');
        self::assertSelectorTextContains('main', 'Bonjour Super.');
        self::assertSame(
            ['/admin/associations', '/admin/utilisateurs'],
            $crawler->filter('.quick-links a')->each(static fn ($link): ?string => $link->attr('href')),
        );
    }

    public function testItListsEveryAssociation(): void
    {
        AssociationFactory::createOne(['name' => 'Union sportive de Sedan']);
        AssociationFactory::createOne(['name' => 'Club de voile']);

        $crawler = $this->client->request('GET', '/admin/associations');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Associations');
        self::assertSame(
            [['Club de voile', 'club-de-voile'], ['Union sportive de Sedan', 'union-sportive-de-sedan']],
            $crawler->filter('tbody tr')->each(static fn ($row): array => $row->filter('td')->slice(0, 2)->each(static fn ($cell): string => $cell->text())),
        );
    }
}
