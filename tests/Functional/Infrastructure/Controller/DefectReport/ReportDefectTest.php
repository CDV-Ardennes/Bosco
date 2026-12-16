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
use App\Domain\Repository\EquipmentRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use Doctrine\ORM\EntityManagerInterface;
use Finite\StateMachine;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\FileFormField;

/**
 * The public defect report form (ADR 0017): every request is anonymous.
 */
final class ReportDefectTest extends WebTestCase
{
    private const string PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0\x1f\x15\xc4\x89\0\0\0\rIDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\0\0\0\0IEND\xaeB`\x82";

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test, and the rate limiter
        // keeps its state between the requests.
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

    public function testAnAnonymousVisitorReportsADefectWithAPhoto(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual, ['name' => 'Minibus', 'serialNumber' => 'AB-123-CD', 'notes' => 'Clé dans le casier 3.']);

        $crawler = $this->client->request('GET', $this->url($equipment));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Signaler un problème');
        self::assertSelectorTextContains('.page-header__context', 'Minibus');
        self::assertSelectorTextContains('.public-page__club', 'Club de voile');
        self::assertSelectorNotExists('.sidebar');
        self::assertSelectorExists('footer a[href="/contact"]');
        self::assertSelectorNotExists('#defect_report_unit');
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('AB-123-CD', $content, 'The page shows the name of the equipment only.');
        self::assertStringNotContainsString('Clé dans le casier 3.', $content);

        $form = $crawler->selectButton('Envoyer le signalement')->form([
            'defect_report[title]' => 'Pneu crevé',
            'defect_report[description]' => 'Le pneu arrière gauche est à plat.',
            'defect_report[firstName]' => 'Camille',
            'defect_report[lastName]' => 'Martin',
            'defect_report[email]' => 'camille@example.com',
            'defect_report[phone]' => '06 12 34 56 78',
        ]);
        $photo = $form['defect_report[photo]'];
        \assert($photo instanceof FileFormField);
        $photo->upload($this->photoFile());
        $this->client->submit($form);

        self::assertResponseRedirects($this->url($equipment).'/merci');
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Merci pour votre signalement');
        self::assertSelectorTextContains('.flash-success', '« Minibus »');

        $report = $this->reports()[0];
        self::assertSame(DefectReportStatus::Pending, $report->status);
        self::assertSame((string) $equipment->id, (string) $report->equipment->id);
        self::assertNull($report->unit);
        self::assertSame('Pneu crevé', $report->title);
        self::assertSame('camille@example.com', $report->reporterEmail->value);
        self::assertSame('06 12 34 56 78', $report->reporterPhone);
        self::assertSame($this->association->id.'/'.$equipment->id.'/defect-reports/'.$report->id.'.png', $report->photoPath);
    }

    public function testTheUnitOfTheUrlIsTheReportedUnit(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, ['name' => 'Gilets', 'unitLabels' => ['M1', 'M2']]);
        $m2 = $equipment->units()[1];

        $crawler = $this->client->request('GET', $this->url($equipment, $m2));

        self::assertSelectorTextContains('.page-header__context', 'Gilets · M2');
        self::assertSelectorNotExists('#defect_report_unit');
        $this->client->submit($crawler->selectButton('Envoyer le signalement')->form($this->validData()));

        self::assertResponseRedirects($this->url($equipment).'/merci');
        self::assertSame((string) $m2->id, (string) $this->reports()[0]->unit?->id);
    }

    public function testAPooledEquipmentOffersAnOptionalChoiceOfTheUnitsThatAreNotDecommissioned(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, ['unitLabels' => ['M2', 'M1', 'L1']]);
        [, $m1, $m2] = $equipment->units();
        $this->changeUnitState($equipment, $m1, EquipmentState::Decommissioned);

        $crawler = $this->client->request('GET', $this->url($equipment));

        self::assertSame(
            ['Je ne sais pas', 'L1', 'M2'],
            $crawler->filter('#defect_report_unit option')->each(static fn ($option): string => $option->text()),
        );
        $this->client->submit($crawler->selectButton('Envoyer le signalement')->form($this->validData()));
        self::assertResponseRedirects();
        self::assertNull($this->reports()[0]->unit);

        $crawler = $this->client->request('GET', $this->url($equipment));
        $this->client->submit($crawler->selectButton('Envoyer le signalement')->form($this->validData() + ['defect_report[unit]' => (string) $m2->id]));
        self::assertResponseRedirects();
        self::assertSame(
            [(string) $m2->id],
            array_values(array_filter(array_map(static fn (DefectReport $report): ?string => null === $report->unit ? null : (string) $report->unit->id, $this->reports()))),
        );
    }

    public function testAQuantityEquipmentCanBeReported(): void
    {
        $equipment = $this->equipment(ProcessingMode::Quantity);

        $crawler = $this->client->request('GET', $this->url($equipment));
        $this->client->submit($crawler->selectButton('Envoyer le signalement')->form($this->validData()));

        self::assertResponseRedirects($this->url($equipment).'/merci');
        self::assertCount(1, $this->reports());
    }

    public function testADecommissionedEquipmentOrUnitCannotBeReported(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual);
        $equipment->changeStateTo(new StateMachine(), EquipmentState::Decommissioned);
        self::getContainer()->get(EquipmentRepository::class)->save($equipment);
        $pooled = $this->equipment(ProcessingMode::Pooled, ['unitLabels' => ['M1']]);
        $m1 = $pooled->units()[0];
        $this->changeUnitState($pooled, $m1, EquipmentState::Decommissioned);

        foreach ([$this->url($equipment), $this->url($pooled, $m1)] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextSame('h1', 'Signalement impossible');
            self::assertSelectorTextContains('.flash-error', 'Ce matériel est décommissionné.');
            self::assertSelectorNotExists('form');

            $this->client->request('POST', $url, ['defect_report' => ['title' => 'Cassé']]);
            self::assertResponseStatusCodeSame(409);
        }
        self::assertSame([], $this->reports());
    }

    public function testAnEquipmentOfAnotherAssociationOrAnUnknownUnitIsNotFound(): void
    {
        $other = EquipmentFactory::new()->individual()->create();
        $pooled = $this->equipment(ProcessingMode::Pooled, ['unitLabels' => ['M1']]);
        $otherUnit = EquipmentFactory::createOne(['category' => CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]), 'unitLabels' => ['M1']])->units()[0];

        $this->client->request('GET', '/club-de-voile/signaler/'.$other->id);
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', $this->url($pooled, $otherUnit));
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnInvalidFormIsShownAgainWithItsErrors(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual);

        $crawler = $this->client->request('GET', $this->url($equipment));
        $this->client->submit($crawler->selectButton('Envoyer le signalement')->form(['defect_report[email]' => 'not an email'] + $this->validData()));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Adresse e-mail invalide.');
        self::assertSame([], $this->reports());
    }

    public function testThePublicSubmissionIsRateLimited(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual);
        $form = $this->client->request('GET', $this->url($equipment))->selectButton('Envoyer le signalement')->form($this->validData());

        for ($i = 0; $i < 5; ++$i) {
            $this->client->submit($form);
            self::assertResponseRedirects($this->url($equipment).'/merci');
        }
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextSame('h1', 'Trop de signalements');
        self::assertCount(5, $this->reports());

        // Opening the form is not limited.
        $this->client->request('GET', $this->url($equipment));
        self::assertResponseIsSuccessful();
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

    private function changeUnitState(Equipment $equipment, EquipmentUnit $unit, EquipmentState $state): void
    {
        $equipment->changeUnitStateTo(new StateMachine(), $unit->id, $state);
        self::getContainer()->get(EquipmentRepository::class)->save($equipment);
    }

    /**
     * @return array<string, string>
     */
    private function validData(): array
    {
        return [
            'defect_report[title]' => 'Sangle déchirée',
            'defect_report[description]' => 'La sangle ventrale est déchirée.',
            'defect_report[firstName]' => 'Camille',
            'defect_report[lastName]' => 'Martin',
            'defect_report[email]' => 'camille@example.com',
        ];
    }

    /**
     * @return list<DefectReport>
     */
    private function reports(): array
    {
        $this->em->clear();

        return $this->em->getRepository(DefectReport::class)->findBy([], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    private function url(Equipment $equipment, ?EquipmentUnit $unit = null): string
    {
        return '/club-de-voile/signaler/'.$equipment->id.(null === $unit ? '' : '/'.$unit->id);
    }

    private function photoFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'photo').'.png';
        file_put_contents($path, self::PNG);

        return $path;
    }
}
