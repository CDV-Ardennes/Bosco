<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\PublicItem;

use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\StorageLocationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Finite\StateMachine;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The public page of an equipment or of a unit, which its QR code opens (ADR 0029).
 */
final class ShowPublicItemTest extends WebTestCase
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

    public function testAnAnonymousVisitorSeesTheStateOfAUnitAndCanReportAProblem(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, ['name' => 'Gilets', 'unitLabels' => ['M1'], 'notes' => 'Rangés au hangar.', 'priceAtArrival' => 4990]);
        $unit = $equipment->units()[0];
        $equipment->changeUnitStateTo(new StateMachine(), $unit->id, EquipmentState::OutOfService, 'Boucle cassée');
        $this->save($equipment);

        $crawler = $this->client->request('GET', $this->url($equipment, $unit));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.public-page__club', 'Club de voile');
        self::assertSelectorTextSame('h1', 'Gilets');
        self::assertSelectorTextSame('.page-header__context', 'Unité M1');
        self::assertSelectorTextSame('.state', 'Hors-service');
        self::assertSelectorTextContains('.status-comment', 'Boucle cassée');
        self::assertSame('/club-de-voile/signaler/'.$equipment->id.'/'.$unit->id, $crawler->selectLink('Signaler un problème')->attr('href'));
        self::assertSame('/aide/qr-codes', $crawler->selectLink('Qu’est-ce que ce QR code ?')->attr('href'));
        self::assertSelectorNotExists('.sidebar');
        self::assertSelectorExists('footer a[href="/contact"]');
        self::assertSelectorTextNotContains('main', 'Voir dans Bosco');
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('Rangés au hangar.', $content, 'The page shows no other data of the equipment.');
        self::assertStringNotContainsString('49,90', $content);
    }

    public function testAnAnonymousVisitorReadsTheLocationOfAnEquipmentAndOfItsUnits(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, [
            'storageLocation' => StorageLocationFactory::createOne(['association' => $this->association, 'name' => 'Voilerie']),
            'locationDetail' => 'Rack 01',
            'unitLabels' => ['M1', 'M2'],
            'unitLocations' => ['M2' => StorageLocationFactory::createOne(['association' => $this->association, 'name' => 'Remorque'])],
        ]);
        [$m1, $m2] = $equipment->units();

        foreach ([[$this->url($equipment), 'Voilerie, Rack 01'], [$this->url($equipment, $m1), 'Voilerie, Rack 01'], [$this->url($equipment, $m2), 'Remorque']] as [$url, $place]) {
            $this->client->request('GET', $url);

            self::assertResponseIsSuccessful();
            self::assertSelectorTextSame('#public-item-location + p', $place);
            self::assertSelectorNotExists('#public-item-location + p a', 'The page of the location is for the members.');
        }

        $this->client->request('GET', $this->url($this->equipment(ProcessingMode::Individual)));
        self::assertSelectorNotExists('#public-item-location');
    }

    public function testTheReportButtonOfAnEquipmentOpensTheFormOfTheEquipment(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual, ['name' => 'Minibus']);

        $crawler = $this->client->request('GET', $this->url($equipment));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Minibus');
        self::assertSelectorNotExists('.page-header__context');
        self::assertSelectorTextSame('.state', 'En service');
        self::assertSelectorNotExists('.status-comment');
        self::assertSame('/club-de-voile/signaler/'.$equipment->id, $crawler->selectLink('Signaler un problème')->attr('href'));
    }

    public function testAPooledEquipmentListsItsUnitsWithTheirStatesInsteadOfAState(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, ['name' => 'Gilets', 'unitLabels' => ['M2', 'M1', 'M3']]);
        [$m1, $m2, $m3] = $equipment->units();
        $equipment->changeUnitStateTo(new StateMachine(), $m2->id, EquipmentState::OutOfService, 'Boucle cassée');
        $equipment->changeUnitStateTo(new StateMachine(), $m3->id, EquipmentState::Decommissioned);
        $this->save($equipment);

        $crawler = $this->client->request('GET', $this->url($equipment));

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#public-item-state');
        $units = $crawler->filter('#public-item-units + .results li');
        self::assertSame(['M1 En service', 'M2 Hors-service'], $units->each(static fn ($unit): string => (string) preg_replace('/\s+/', ' ', trim($unit->text()))), 'The decommissioned unit is hidden.');
        self::assertSame([$this->url($equipment, $m1), $this->url($equipment, $m2)], $units->filter('a')->each(static fn ($link): ?string => $link->attr('href')));
        self::assertSelectorTextNotContains('main', 'Boucle cassée');
        self::assertSame('/club-de-voile/signaler/'.$equipment->id, $crawler->selectLink('Signaler un problème')->attr('href'));
    }

    public function testThePageOfAUnitOrOfAnIndividualEquipmentHasNoUnitList(): void
    {
        $pooled = $this->equipment(ProcessingMode::Pooled, ['unitLabels' => ['M1', 'M2']]);

        foreach ([$this->url($pooled, $pooled->units()[0]), $this->url($this->equipment(ProcessingMode::Individual))] as $url) {
            $this->client->request('GET', $url);

            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists('#public-item-units', $url);
        }
    }

    public function testADecommissionedItemShowsItsStateAndNoReportButton(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual);
        $equipment->changeStateTo(new StateMachine(), EquipmentState::Decommissioned);
        $pooled = $this->equipment(ProcessingMode::Pooled, ['unitLabels' => ['M1']]);
        $unit = $pooled->units()[0];
        $pooled->changeUnitStateTo(new StateMachine(), $unit->id, EquipmentState::Decommissioned);
        $this->save($equipment);
        $this->save($pooled);

        foreach ([$this->url($equipment), $this->url($pooled, $unit)] as $url) {
            $this->client->request('GET', $url);

            self::assertResponseIsSuccessful();
            self::assertSelectorTextSame('.state', 'Décommissionné');
            self::assertSelectorTextNotContains('main', 'Signaler un problème');
        }
    }

    public function testAMemberOfTheAssociationSeesALinkToTheEquipmentPage(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual);
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));

        $crawler = $this->client->request('GET', $this->url($equipment));

        self::assertSame('/club-de-voile/materiel/'.$equipment->id, $crawler->selectLink('Voir dans Bosco')->attr('href'));
    }

    public function testAMemberOfAnotherAssociationSeesNoLinkToTheEquipmentPage(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual);
        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne()]));

        $this->client->request('GET', $this->url($equipment));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextNotContains('main', 'Voir dans Bosco');
    }

    public function testAnUnknownItemAnswers404(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, ['unitLabels' => ['M1']]);
        $other = $this->equipment(ProcessingMode::Pooled, ['unitLabels' => ['M1']]);

        $this->client->request('GET', $this->url($equipment, $other->units()[0]));
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/autre-club/fiche/'.$equipment->id);
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function equipment(ProcessingMode $processingMode, array $attributes = []): Equipment
    {
        return EquipmentFactory::createOne([
            'category' => CategoryFactory::createOne(['association' => $this->association, 'processingMode' => $processingMode]),
        ] + $attributes);
    }

    private function save(Equipment $equipment): void
    {
        self::getContainer()->get(EquipmentRepository::class)->save($equipment);
    }

    private function url(Equipment $equipment, ?EquipmentUnit $unit = null): string
    {
        return '/club-de-voile/fiche/'.$equipment->id.(null === $unit ? '' : '/'.$unit->id);
    }
}
