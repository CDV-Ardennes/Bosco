<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Design;

use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DesignSystemTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItShowsTheComponentsToALoggedInUser(): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne()]));

        $this->client->request('GET', '/_design');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Système de design');
        self::assertSelectorExists('.bib--repair');
    }

    public function testItAsksAnAnonymousVisitorToLogIn(): void
    {
        $this->client->request('GET', '/_design');

        self::assertResponseRedirects('/login');
    }
}
