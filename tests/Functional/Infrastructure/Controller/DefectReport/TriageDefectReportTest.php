<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\DefectReport;

use App\Domain\Model\Association;
use App\Domain\Model\DefectReport;
use App\Domain\Model\DefectReportStatus;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Service\PhotoStorage;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\DefectReportFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * The defect reports in the back-office, and the QR codes of the equipment page (ADR 0017).
 */
final class TriageDefectReportTest extends WebTestCase
{
    private const string PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0\x1f\x15\xc4\x89\0\0\0\rIDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\0\0\0\0IEND\xaeB`\x82";

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;
    private User $member;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $this->member = UserFactory::createOne(['association' => $this->association, 'firstName' => 'Jane', 'lastName' => 'Doe']);
        $this->client->loginUser($this->member);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheListShowsThePendingReportsByDefault(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, ['name' => 'Gilets', 'unitLabels' => ['M1']]);
        $this->report($equipment, ['title' => 'Boucle cassée', 'unit' => $equipment->units()[0], 'firstName' => 'Camille', 'lastName' => 'Martin']);
        $ignored = $this->report($equipment, ['title' => 'Doublon']);
        $ignored->ignore($this->member);
        self::getContainer()->get(DefectReportRepository::class)->save($ignored);
        DefectReportFactory::createOne(['title' => 'Autre association']);

        $crawler = $this->client->request('GET', '/club-de-voile/signalements');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Signalements');
        self::assertSelectorTextSame('.status-filter [aria-current=page]', 'En attente');
        self::assertSame(['Boucle cassée'], $crawler->filter('tbody td:first-child')->each(static fn ($cell): string => $cell->text()));
        self::assertSelectorTextContains('tbody', 'Gilets · M1');
        self::assertSelectorTextContains('tbody', 'Camille Martin');

        $crawler = $this->client->request('GET', '/club-de-voile/signalements?statut=ignored');
        self::assertSelectorTextSame('.status-filter [aria-current=page]', 'Ignoré');
        self::assertSame(['Doublon'], $crawler->filter('tbody td:first-child')->each(static fn ($cell): string => $cell->text()));

        $this->client->request('GET', '/club-de-voile/signalements?statut=acknowledged');
        self::assertSelectorTextContains('.empty', 'Aucun signalement avec ce statut.');

        $this->client->request('GET', '/club-de-voile/signalements?statut=unknown');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheDetailShowsTheReportTheContactAndThePhoto(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual, ['name' => 'Minibus']);
        $report = $this->report($equipment, [
            'title' => 'Pneu crevé',
            'description' => 'Le pneu arrière gauche est à plat.',
            'firstName' => 'Camille',
            'lastName' => 'Martin',
            'email' => 'camille@example.com',
            'phone' => '06 12 34 56 78',
        ]);
        $path = $report->photoPathFor('png');
        $stream = fopen('php://memory', 'r+') ?: throw new \RuntimeException('No memory stream.');
        fwrite($stream, self::PNG);
        rewind($stream);
        self::getContainer()->get(PhotoStorage::class)->store($path, $stream);
        $report->attachPhoto($path);
        self::getContainer()->get(DefectReportRepository::class)->save($report);

        $crawler = $this->client->request('GET', $this->url($report));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Signalement « Pneu crevé »');
        self::assertSelectorTextContains('#details-title + .plate', 'Le pneu arrière gauche est à plat.');
        self::assertSelectorTextContains('#details-title + .plate', 'En service');
        self::assertSelectorTextContains('#reporter-title + .plate', 'Camille Martin');
        self::assertSelectorTextContains('#reporter-title + .plate', 'camille@example.com');
        self::assertSelectorTextContains('#reporter-title + .plate', '06 12 34 56 78');
        $photoUrl = $this->url($report).'/photo';
        self::assertSame($photoUrl, $crawler->filter('img.inventory-photo')->attr('src'));

        $this->client->request('GET', $photoUrl);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame(self::PNG, $this->client->getInternalResponse()->getContent());
    }

    public function testIgnoringAReportLeavesTheEquipmentUntouched(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual);
        $report = $this->report($equipment);

        $this->client->request('GET', $this->url($report));
        $this->client->submitForm('Ignorer');

        self::assertResponseRedirects($this->url($report));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Le signalement a été ignoré.');
        self::assertSelectorTextContains('#triage-title + p', 'Ignoré le');
        self::assertSelectorTextContains('#triage-title + p', 'par Jane Doe');
        self::assertSelectorNotExists('form[action$="/prendre-en-compte"]');
        $reloaded = $this->reloaded($report);
        self::assertSame(DefectReportStatus::Ignored, $reloaded->status);
        self::assertSame(EquipmentState::InService, $reloaded->equipment->state);
    }

    public function testAcknowledgingAReportCanPutTheUnitOutOfService(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, ['unitLabels' => ['M1', 'M2']]);
        $m2 = $equipment->units()[1];
        $report = $this->report($equipment, ['unit' => $m2]);

        $crawler = $this->client->request('GET', $this->url($report));
        self::assertSelectorTextContains('label[for=put_out_of_service]', 'Passer M2 à l’état « Hors-service »');
        $form = $crawler->selectButton('Prendre en compte')->form();
        $putOutOfService = $form['put_out_of_service'];
        \assert($putOutOfService instanceof ChoiceFormField);
        $putOutOfService->tick();
        $this->client->submit($form);

        self::assertResponseRedirects($this->url($report));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'le matériel est passé à l’état « Hors-service »');
        $reloaded = $this->reloaded($report);
        self::assertSame(DefectReportStatus::Acknowledged, $reloaded->status);
        self::assertSame((string) $this->member->id, (string) $reloaded->processedBy?->id);
        [$m1, $m2] = $reloaded->equipment->units();
        self::assertSame(EquipmentState::InService, $m1->state);
        self::assertSame(EquipmentState::OutOfService, $m2->state);
    }

    public function testAcknowledgingWithoutTheOptionKeepsTheState(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual);
        $report = $this->report($equipment);

        $this->client->request('GET', $this->url($report));
        $this->client->submitForm('Prendre en compte');

        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Le signalement a été pris en compte.');
        $reloaded = $this->reloaded($report);
        self::assertSame(DefectReportStatus::Acknowledged, $reloaded->status);
        self::assertSame(EquipmentState::InService, $reloaded->equipment->state);
    }

    #[TestWith([ProcessingMode::Quantity])]
    #[TestWith([ProcessingMode::Pooled])]
    public function testAQuantityEquipmentOrAPooledReportWithoutUnitIsNotPutOutOfService(ProcessingMode $processingMode): void
    {
        $equipment = $this->equipment($processingMode, ['unitLabels' => ProcessingMode::Pooled === $processingMode ? ['M1'] : []]);
        $report = $this->report($equipment);

        $this->client->request('GET', $this->url($report));
        self::assertSelectorNotExists('#put_out_of_service');
        self::assertSelectorTextContains('#triage-title + form', 'La prise en compte ne change pas l’état du matériel.');

        $this->client->request('POST', $this->url($report).'/prendre-en-compte', ['_token' => 'csrf-token', 'put_out_of_service' => '1']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Le signalement n’a pas pu être pris en compte.');
        self::assertTrue($this->reloaded($report)->isPending());
    }

    public function testAProcessedReportIsFinal(): void
    {
        $report = $this->report($this->equipment(ProcessingMode::Individual));

        $this->client->request('GET', $this->url($report));
        $this->client->request('POST', $this->url($report).'/ignorer', ['_token' => 'csrf-token']);
        self::assertResponseRedirects($this->url($report));
        $this->client->request('POST', $this->url($report).'/prendre-en-compte', ['_token' => 'csrf-token', 'put_out_of_service' => '1']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash-error', 'Le signalement n’a pas pu être pris en compte.');
        $reloaded = $this->reloaded($report);
        self::assertSame(DefectReportStatus::Ignored, $reloaded->status);
        self::assertSame(EquipmentState::InService, $reloaded->equipment->state);
    }

    public function testTheEquipmentPageShowsTheQrCodeOfTheEquipmentAndALinkPerUnit(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, ['name' => 'Gilets', 'unitLabels' => ['M1', 'M2']]);
        [$m1, $m2] = $equipment->units();
        $equipment->changeUnitStateTo(new StateMachine(), $m2->id, EquipmentState::Decommissioned);
        self::getContainer()->get(EquipmentRepository::class)->save($equipment);
        $equipmentUrl = '/club-de-voile/materiel/'.$equipment->id;

        $crawler = $this->client->request('GET', $equipmentUrl);

        self::assertSame($equipmentUrl.'/qr-code', $crawler->filter('.qr-code img')->attr('src'));
        self::assertSame('/club-de-voile/signaler/'.$equipment->id, $crawler->selectLink('Ouvrir le formulaire public')->attr('href'));
        self::assertSame(
            [$equipmentUrl.'/units/'.$m1->id.'/qr-code/imprimer'],
            $crawler->filter('.units a[aria-label^="QR code"]')->each(static fn ($link): ?string => $link->attr('href')),
            'A decommissioned unit has no QR code.',
        );

        foreach ([$equipmentUrl.'/qr-code', $equipmentUrl.'/units/'.$m1->id.'/qr-code'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Type', 'image/svg+xml');
            self::assertStringContainsString('<svg', (string) $this->client->getResponse()->getContent());
            self::assertStringContainsString('href="data:image/svg+xml;base64,', (string) $this->client->getResponse()->getContent(), 'The QR code shows the Bosco logo.');
        }
    }

    public function testTheBackOfficePagesAreForTheMembersOfTheAssociation(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual);
        $report = $this->report($equipment);
        $paths = [
            '/club-de-voile/signalements',
            $this->url($report),
            $this->url($report).'/photo',
            '/club-de-voile/materiel/'.$equipment->id.'/qr-code',
        ];

        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne()]));
        foreach ($paths as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(403, $path);
        }
        $this->client->request('POST', $this->url($report).'/ignorer', ['_token' => 'csrf-token']);
        self::assertResponseStatusCodeSame(403);

        $this->client->getCookieJar()->clear();
        foreach ($paths as $path) {
            $this->client->request('GET', $path);
            self::assertResponseRedirects('/login', message: $path);
        }
        self::assertTrue($this->reloaded($report)->isPending());
    }

    public function testAReportOfAnotherAssociationIsNotFound(): void
    {
        $other = DefectReportFactory::createOne();

        $this->client->request('GET', '/club-de-voile/signalements/'.$other->id);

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

    /**
     * @param array<string, mixed> $attributes
     */
    private function report(Equipment $equipment, array $attributes = []): DefectReport
    {
        \assert(!isset($attributes['unit']) || $attributes['unit'] instanceof EquipmentUnit);

        return DefectReportFactory::createOne(['equipment' => $equipment] + $attributes);
    }

    private function reloaded(DefectReport $report): DefectReport
    {
        $this->em->clear();

        return self::getContainer()->get(DefectReportRepository::class)->get($this->association->id, $report->id);
    }

    private function url(DefectReport $report): string
    {
        return '/club-de-voile/signalements/'.$report->id;
    }
}
