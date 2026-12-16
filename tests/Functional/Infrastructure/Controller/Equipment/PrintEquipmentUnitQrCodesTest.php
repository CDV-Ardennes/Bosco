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
use App\Infrastructure\Twig\ItemQrCode;
use App\Tests\Support\FakeGotenberg;
use Doctrine\ORM\EntityManagerInterface;
use Finite\StateMachine;
use Symfony\Bridge\PhpUnit\Attribute\UseRecord;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;

/**
 * The PDF sheet of 40 × 40 mm stickers with the QR code of each unit of a pooled equipment (issue #36, ADR 0032).
 */
final class PrintEquipmentUnitQrCodesTest extends WebTestCase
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
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));
        self::mockTime('2026-12-16 10:00:00');
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    /**
     * The exchange with Gotenberg is recorded: SYMFONY_HTTP_RECORDER=record records it again, with the gotenberg
     * service of compose.yaml.
     */
    #[UseRecord]
    public function testTheSheetIsAPdfThatTheBrowserShows(): void
    {
        $equipment = $this->pooledEquipment(['M1', 'M2'], 'Gilets M (2022)');

        $this->client->request('GET', '/club-de-voile/materiel/'.$equipment->id.'/units/qr-codes/imprimer');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertResponseHeaderSame('Content-Disposition', 'inline; filename=etiquettes-gilets-m-2022-2026-12-16.pdf');
        self::assertStringStartsWith('%PDF-', $this->client->getInternalResponse()->getContent());
    }

    public function testTheSheetHasAStickerForEachUnitThatIsNotDecommissioned(): void
    {
        $gotenberg = FakeGotenberg::replace(self::getContainer());
        $equipment = $this->pooledEquipment(['M10', 'M2', 'M1', 'M3']);
        $this->decommission($equipment, 'M3');

        $this->client->request('GET', '/club-de-voile/materiel/'.$equipment->id.'/units/qr-codes/imprimer');

        $sheet = $gotenberg->html();
        self::assertSame(['M1', 'M2', 'M10'], $sheet->filter('.sticker-sheet > .sticker .sticker__label')->each(static fn (Crawler $label): string => $label->text()));
        $itemQrCode = self::getContainer()->get(ItemQrCode::class);
        self::assertSame(
            array_map(static fn (string $label): string => $itemQrCode->dataUri($equipment, $equipment->unitByLabel($label)), ['M1', 'M2', 'M10']),
            $sheet->filter('.sticker img')->each(static fn (Crawler $image): ?string => $image->attr('src')),
        );
    }

    public function testTheEquipmentPageOpensTheSheetInANewTab(): void
    {
        $equipment = $this->pooledEquipment(['M1']);
        $equipmentUrl = '/club-de-voile/materiel/'.$equipment->id;

        $crawler = $this->client->request('GET', $equipmentUrl);

        $link = $crawler->selectLink('Imprimer les QR codes des unités');
        self::assertSame($equipmentUrl.'/units/qr-codes/imprimer', $link->attr('href'));
        self::assertSame('_blank', $link->attr('target'));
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
    private function pooledEquipment(array $unitLabels, string $name = 'Gilets'): Equipment
    {
        return EquipmentFactory::createOne([
            'category' => CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]),
            'name' => $name,
            'unitLabels' => $unitLabels,
        ]);
    }

    private function decommission(Equipment $equipment, string $unitLabel): void
    {
        $equipment->changeUnitStateTo(new StateMachine(), $equipment->unitByLabel($unitLabel)->id, EquipmentState::Decommissioned);
        $this->em->flush();
    }
}
