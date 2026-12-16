<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Equipment;

use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Finite\StateMachine;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;

/**
 * The sheet that prints a 40 × 40 mm sticker with the QR code of each unit of a pooled equipment (issue #36).
 */
final class PrintEquipmentUnitQrCodesTest extends WebTestCase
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
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheSheetHasAStickerForEachUnitThatIsNotDecommissioned(): void
    {
        $equipment = $this->pooledEquipment(['M10', 'M2', 'M1', 'M3']);
        $this->decommission($equipment, 'M3');
        $equipmentUrl = '/club-de-voile/materiel/'.$equipment->id;

        $crawler = $this->client->request('GET', $equipmentUrl.'/units/qr-codes/imprimer');

        self::assertResponseIsSuccessful();
        self::assertSame(['M1', 'M2', 'M10'], $crawler->filter('.sticker__label')->each(static fn (Crawler $label): string => $label->text()));
        $expectedSources = array_map(
            static fn (string $label): string => $equipmentUrl.'/units/'.$equipment->unitByLabel($label)->id.'/qr-code',
            ['M1', 'M2', 'M10'],
        );
        self::assertSame($expectedSources, $crawler->filter('.sticker img')->each(static fn (Crawler $image): ?string => $image->attr('src')));
        self::assertSame($equipmentUrl, $crawler->filter('.back-link')->attr('href'));
    }

    /**
     * The stickers flow in one grid, and the browser makes the pages: 28 stickers on an A4 page at 100 %, fewer per row
     * at a higher scale (issue #75).
     */
    public function testTheStickersFlowInOneGrid(): void
    {
        $equipment = $this->pooledEquipment(array_map(static fn (int $number): string => 'M'.$number, range(1, 29)));

        $this->client->request('GET', '/club-de-voile/materiel/'.$equipment->id.'/units/qr-codes/imprimer');

        self::assertSelectorCount(29, '.sticker-sheet > .sticker');
        self::assertSelectorNotExists('.sticker-sheet__page');
    }

    public function testTheSheetSaysHowToPrintWithoutTheHeadersAndFootersOfTheBrowser(): void
    {
        $equipment = $this->pooledEquipment(['M1']);

        $this->client->request('GET', '/club-de-voile/materiel/'.$equipment->id.'/units/qr-codes/imprimer');

        self::assertAnySelectorTextSame(
            '.page-header__context',
            "Pour une impression sans en-têtes ni pieds de page, décochez l’option «\u{a0}En-têtes et pieds de page\u{a0}» dans la fenêtre d’impression.",
        );
    }

    public function testTheEquipmentPageLinksToTheSheet(): void
    {
        $equipment = $this->pooledEquipment(['M1']);
        $equipmentUrl = '/club-de-voile/materiel/'.$equipment->id;

        $crawler = $this->client->request('GET', $equipmentUrl);

        self::assertSame($equipmentUrl.'/units/qr-codes/imprimer', $crawler->selectLink('Imprimer les QR codes des unités')->attr('href'));
    }

    public function testAnEquipmentWithNoUnitToLabelHasNoSheet(): void
    {
        $withoutUnit = $this->pooledEquipment([]);
        $decommissioned = $this->pooledEquipment(['M1']);
        $this->decommission($decommissioned, 'M1');

        foreach ([$withoutUnit, $decommissioned] as $equipment) {
            $equipmentUrl = '/club-de-voile/materiel/'.$equipment->id;

            $crawler = $this->client->request('GET', $equipmentUrl);
            self::assertCount(0, $crawler->selectLink('Imprimer les QR codes des unités'));

            $this->client->request('GET', $equipmentUrl.'/units/qr-codes/imprimer');
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testAnEquipmentThatIsNotPooledOrOfAnotherAssociationIsNotFound(): void
    {
        $individual = EquipmentFactory::createOne([
            'category' => CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Individual]),
        ]);
        $other = EquipmentFactory::createOne([
            'category' => CategoryFactory::createOne(['association' => AssociationFactory::createOne(), 'processingMode' => ProcessingMode::Pooled]),
            'unitLabels' => ['M1'],
        ]);

        foreach ([$individual->id, $other->id, Uuid::v7()] as $id) {
            $path = '/club-de-voile/materiel/'.$id.'/units/qr-codes/imprimer';
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(404, $path);
        }
    }

    public function testTheSheetIsForTheMembersOfTheAssociation(): void
    {
        $path = '/club-de-voile/materiel/'.$this->pooledEquipment(['M1'])->id.'/units/qr-codes/imprimer';

        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne()]));
        $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(403);

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $path);
        self::assertResponseRedirects('/login');
    }

    /**
     * @param list<string> $unitLabels
     */
    private function pooledEquipment(array $unitLabels): Equipment
    {
        return EquipmentFactory::createOne([
            'category' => CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]),
            'unitLabels' => $unitLabels,
        ]);
    }

    private function decommission(Equipment $equipment, string $unitLabel): void
    {
        $equipment->changeUnitStateTo(new StateMachine(), $equipment->unitByLabel($unitLabel)->id, EquipmentState::Decommissioned);
        $this->em->flush();
    }
}
