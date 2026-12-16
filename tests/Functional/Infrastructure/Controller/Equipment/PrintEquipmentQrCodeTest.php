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
use App\Infrastructure\Twig\ItemQrCode;
use App\Tests\Support\FakeGotenberg;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bridge\PhpUnit\Attribute\UseRecord;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\DataCollector\LoggerDataCollector;
use Symfony\Component\HttpKernel\Profiler\Profile;
use Symfony\Component\Uid\Uuid;

/**
 * The PDF document that prints the QR code of an equipment or of a unit on one A4 card (issue #17, ADR 0032).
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

    /**
     * The exchange with Gotenberg is recorded: SYMFONY_HTTP_RECORDER=record records it again, with the gotenberg
     * service of compose.yaml.
     */
    #[UseRecord]
    public function testTheCardIsAPdfThatTheBrowserShows(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual, ['name' => 'Laser 12']);

        $this->client->request('GET', '/club-de-voile/materiel/'.$equipment->id.'/qr-code/imprimer');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertResponseHeaderSame('Content-Disposition', 'inline; filename=qr-code-laser-12.pdf');
        self::assertStringStartsWith('%PDF-', $this->client->getInternalResponse()->getContent());
    }

    public function testTheCardShowsTheQrCodeOfTheEquipment(): void
    {
        $gotenberg = FakeGotenberg::replace(self::getContainer());
        $equipment = $this->equipment(ProcessingMode::Individual, ['name' => 'Laser 12']);

        $this->client->request('GET', '/club-de-voile/materiel/'.$equipment->id.'/qr-code/imprimer');

        $card = $gotenberg->html();
        self::assertSame("Un problème avec l’équipement «\u{a0}Laser 12\u{a0}»\u{a0}?", $card->filter('.qr-print__question')->text());
        self::assertSame('Signalez-le sur Bosco.', $card->filter('.qr-print__action')->text());
        self::assertSame(self::getContainer()->get(ItemQrCode::class)->dataUri($equipment), $card->filter('.qr-print img')->attr('src'));
        self::assertStringStartsWith('data:image/svg+xml;base64,', (string) $card->filter('.qr-print img')->attr('src'));
    }

    public function testTheCardShowsTheQrCodeOfAUnit(): void
    {
        $gotenberg = FakeGotenberg::replace(self::getContainer());
        $equipment = $this->equipment(ProcessingMode::Pooled, ['name' => 'Gilets', 'unitLabels' => ['M1']]);
        $unit = $equipment->units()[0];

        $this->client->request('GET', '/club-de-voile/materiel/'.$equipment->id.'/units/'.$unit->id.'/qr-code/imprimer');

        self::assertResponseHeaderSame('Content-Disposition', 'inline; filename=qr-code-gilets-m1.pdf');
        $card = $gotenberg->html();
        self::assertSame("Un problème avec l’équipement «\u{a0}Gilets · M1\u{a0}»\u{a0}?", $card->filter('.qr-print__question')->text());
        self::assertSame(self::getContainer()->get(ItemQrCode::class)->dataUri($equipment, $unit), $card->filter('.qr-print img')->attr('src'));
    }

    /**
     * Gotenberg answers with an error, or doesn't answer, as when the service is stopped.
     */
    #[TestWith([true])]
    #[TestWith([false])]
    public function testAFailureOfGotenbergShowsAnErrorPage(bool $answers): void
    {
        FakeGotenberg::fail(self::getContainer(), $answers);
        $equipment = $this->equipment(ProcessingMode::Individual, ['name' => 'Laser 12']);
        $equipmentUrl = '/club-de-voile/materiel/'.$equipment->id;

        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', $equipmentUrl.'/qr-code/imprimer');

        self::assertResponseStatusCodeSame(503);
        self::assertSelectorTextSame('h1', 'PDF indisponible');
        self::assertSelectorTextSame('.flash-error', 'Le PDF n’a pas pu être généré. Réessayez dans quelques minutes.');
        self::assertSame($equipmentUrl, $crawler->filter('.back-link')->attr('href'));
        $profile = $this->client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $logger = $profile->getCollector('logger');
        \assert($logger instanceof LoggerDataCollector);
        self::assertSame(1, $logger->countErrors());
    }

    public function testTheEquipmentPageOpensTheCardsInANewTab(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, ['unitLabels' => ['M1']]);
        $equipmentUrl = '/club-de-voile/materiel/'.$equipment->id;

        $crawler = $this->client->request('GET', $equipmentUrl);

        $link = $crawler->selectLink('Imprimer le QR code');
        self::assertSame($equipmentUrl.'/qr-code/imprimer', $link->attr('href'));
        self::assertSame('_blank', $link->attr('target'));
        $unitLink = $crawler->filter('a[aria-label="QR code de l’unité M1"]');
        self::assertSame($equipmentUrl.'/units/'.$equipment->units()[0]->id.'/qr-code/imprimer', $unitLink->attr('href'));
        self::assertSame('_blank', $unitLink->attr('target'));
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

    public function testTheCardIsForTheMembersOfTheAssociation(): void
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
