<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Demo;

use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * With an empty DEMO_ASSOCIATION, the demo is off (ADR 0032), even when an association has the slug of the demo.
 */
final class DemoOffTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private string $demoAssociation;

    protected function setUp(): void
    {
        $demoAssociation = $_SERVER['DEMO_ASSOCIATION'];
        \assert(\is_string($demoAssociation));
        $this->demoAssociation = $demoAssociation;
        $_SERVER['DEMO_ASSOCIATION'] = $_ENV['DEMO_ASSOCIATION'] = '';
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $association = AssociationFactory::createOne(['name' => 'Ski club de Lanildut']);
        UserFactory::new()->associationAdmin()->create(['association' => $association]);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
        $_SERVER['DEMO_ASSOCIATION'] = $_ENV['DEMO_ASSOCIATION'] = $this->demoAssociation;
    }

    public function testTheLandingPageHasNoDemoButton(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[action="/demo"]');
        self::assertSelectorTextNotContains('main', 'Essayer la démo');
    }

    public function testTheDemoIsNotFound(): void
    {
        $this->client->request('POST', '/demo', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseStatusCodeSame(404);
    }
}
