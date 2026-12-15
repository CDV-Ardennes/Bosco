<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\PublicItem;

use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use Doctrine\ORM\EntityManagerInterface;
use Finite\StateMachine;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The short URL of a unit, and the short host (ADR 0029).
 */
final class RedirectShortCodeTest extends WebTestCase
{
    private ?KernelBrowser $client = null;
    private ?EntityManagerInterface $em = null;
    private mixed $shortUrlHost;

    protected function setUp(): void
    {
        $this->shortUrlHost = $_SERVER['SHORT_URL_HOST'] ?? null;
    }

    protected function tearDown(): void
    {
        $this->em?->getConnection()->rollBack();
        $_SERVER['SHORT_URL_HOST'] = $_ENV['SHORT_URL_HOST'] = $this->shortUrlHost;
        parent::tearDown();
    }

    public function testTheShortUrlRedirectsToThePublicPageOfTheUnit(): void
    {
        $this->boot();
        $equipment = $this->pooledEquipment();
        $unit = $equipment->units()[0];

        $this->browser()->request('GET', '/U/'.$unit->shortCode->value);

        self::assertResponseStatusCodeSame(302);
        self::assertResponseRedirects('/club-de-voile/fiche/'.$equipment->id.'/'.$unit->id);
    }

    public function testTheShortUrlOfADecommissionedUnitStillRedirects(): void
    {
        $this->boot();
        $equipment = $this->pooledEquipment();
        $unit = $equipment->units()[0];
        $equipment->changeUnitStateTo(new StateMachine(), $unit->id, EquipmentState::Decommissioned);
        self::getContainer()->get(EquipmentRepository::class)->save($equipment);

        $this->browser()->request('GET', '/U/'.$unit->shortCode->value);

        self::assertResponseRedirects('/club-de-voile/fiche/'.$equipment->id.'/'.$unit->id);
    }

    public function testAnUnknownOrLowercaseCodeAnswers404(): void
    {
        $this->boot();
        $code = $this->pooledEquipment()->units()[0]->shortCode->value;
        $unknown = '000000' === $code ? '000001' : '000000';

        foreach (['/U/'.$unknown, '/U/'.strtolower($code), '/u/'.$code, '/U/'.$code.'0'] as $path) {
            $this->browser()->request('GET', $path);

            self::assertResponseStatusCodeSame(404, $path);
        }
    }

    public function testOnTheShortHostTheShortUrlRedirectsToTheMainHost(): void
    {
        $this->boot('b.example.fr');
        $equipment = $this->pooledEquipment();
        $unit = $equipment->units()[0];

        $this->browser()->request('GET', 'https://B.EXAMPLE.FR/U/'.$unit->shortCode->value);

        self::assertResponseRedirects('http://localhost/club-de-voile/fiche/'.$equipment->id.'/'.$unit->id);
    }

    public function testTheShortHostServesTheShortUrlsOnly(): void
    {
        $this->boot('b.example.fr');
        $equipment = $this->pooledEquipment();

        foreach (['/login', '/club-de-voile/fiche/'.$equipment->id, '/club-de-voile/signaler/'.$equipment->id] as $path) {
            $this->browser()->request('GET', 'https://b.example.fr'.$path);

            self::assertResponseStatusCodeSame(404, $path);
        }

        $this->browser()->request('GET', 'https://localhost/club-de-voile/fiche/'.$equipment->id);
        self::assertResponseIsSuccessful('The main host still serves the other pages.');
    }

    /**
     * Boots the kernel with the short host. The container reads the environment variable once, at its first use.
     */
    private function boot(string $shortUrlHost = ''): void
    {
        $_SERVER['SHORT_URL_HOST'] = $_ENV['SHORT_URL_HOST'] = $shortUrlHost;
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    private function browser(): KernelBrowser
    {
        \assert(null !== $this->client);

        return $this->client;
    }

    private function pooledEquipment(): Equipment
    {
        $association = AssociationFactory::createOne(['name' => 'Club de voile']);

        return EquipmentFactory::createOne([
            'category' => CategoryFactory::createOne(['association' => $association, 'processingMode' => ProcessingMode::Pooled]),
            'unitLabels' => ['M1'],
        ]);
    }
}
