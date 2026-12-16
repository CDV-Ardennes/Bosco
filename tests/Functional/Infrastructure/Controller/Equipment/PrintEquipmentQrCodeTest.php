<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Equipment;

use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\ProcessingMode;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The page that prints the QR code of the public defect report form, one card per page (issue #17).
 */
final class PrintEquipmentQrCodeTest extends WebTestCase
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

    public function testThePageShowsTheCardOfTheEquipment(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual, ['name' => 'Laser 12']);
        $equipmentUrl = '/club-de-voile/materiel/'.$equipment->id;

        $crawler = $this->client->request('GET', $equipmentUrl.'/qr-code/imprimer');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.qr-print__question', "Un problème avec l’équipement «\u{a0}Laser 12\u{a0}»\u{a0}?");
        self::assertSelectorTextSame('.qr-print__action', 'Signalez-le sur Bosco.');
        self::assertSame($equipmentUrl.'/qr-code', $crawler->filter('.qr-print img')->attr('src'));
        self::assertSame($equipmentUrl, $crawler->filter('.back-link')->attr('href'));
    }

    public function testThePageShowsTheCardOfAUnit(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, ['name' => 'Gilets', 'unitLabels' => ['M1']]);
        $unit = $equipment->units()[0];
        $unitUrl = '/club-de-voile/materiel/'.$equipment->id.'/units/'.$unit->id;

        $crawler = $this->client->request('GET', $unitUrl.'/qr-code/imprimer');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.qr-print__question', "Un problème avec l’équipement «\u{a0}Gilets · M1\u{a0}»\u{a0}?");
        self::assertSame($unitUrl.'/qr-code', $crawler->filter('.qr-print img')->attr('src'));
    }

    public function testThePageSaysHowToPrintWithoutTheHeadersAndFootersOfTheBrowser(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual, ['name' => 'Laser 12']);

        $this->client->request('GET', '/club-de-voile/materiel/'.$equipment->id.'/qr-code/imprimer');

        self::assertAnySelectorTextSame(
            '.page-header__context',
            "Pour une impression sans en-têtes ni pieds de page, décochez l’option «\u{a0}En-têtes et pieds de page\u{a0}» dans la fenêtre d’impression.",
        );
    }

    public function testTheEquipmentPageLinksToThePrintPage(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual);
        $equipmentUrl = '/club-de-voile/materiel/'.$equipment->id;

        $crawler = $this->client->request('GET', $equipmentUrl);

        self::assertSame($equipmentUrl.'/qr-code/imprimer', $crawler->selectLink('Imprimer le QR code')->attr('href'));
    }

    public function testAnUnknownEquipmentOrUnitIsNotFound(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, ['unitLabels' => ['M1']]);
        $paths = [
            '/club-de-voile/materiel/'.Uuid::v7().'/qr-code/imprimer',
            '/club-de-voile/materiel/'.$equipment->id.'/units/'.Uuid::v7().'/qr-code/imprimer',
            '/club-de-voile/materiel/'.$this->otherEquipment()->id.'/qr-code/imprimer',
        ];

        foreach ($paths as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(404, $path);
        }
    }

    public function testThePageIsForTheMembersOfTheAssociation(): void
    {
        $path = '/club-de-voile/materiel/'.$this->equipment(ProcessingMode::Individual)->id.'/qr-code/imprimer';

        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne()]));
        $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(403);

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $path);
        self::assertResponseRedirects('/login');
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

    private function otherEquipment(): Equipment
    {
        return EquipmentFactory::createOne([
            'category' => CategoryFactory::createOne(['association' => AssociationFactory::createOne(), 'processingMode' => ProcessingMode::Individual]),
        ]);
    }
}
