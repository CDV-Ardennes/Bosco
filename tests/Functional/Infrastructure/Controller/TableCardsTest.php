<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller;

use App\Domain\Model\Association;
use App\Domain\Model\ProcessingMode;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\DefectReportFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\StorageLocationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * On a phone, a table shows each row as a card, and each cell shows the label of its column from its data-label
 * attribute (ADR 0025). The label must be the header of the column.
 */
final class TableCardsTest extends WebTestCase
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

    /**
     * @return iterable<string, array{string}>
     */
    public static function lists(): iterable
    {
        yield 'equipment' => ['/club-de-voile/materiel'];
        yield 'categories' => ['/club-de-voile/categories'];
        yield 'storage locations' => ['/club-de-voile/emplacements'];
        yield 'new equipment' => ['/club-de-voile/materiel/new'];
        yield 'defect reports' => ['/club-de-voile/signalements'];
        yield 'valuation' => ['/club-de-voile/materiel/valorisation'];
    }

    #[DataProvider('lists')]
    public function testEachCellOfAListHasTheLabelOfItsColumn(string $path): void
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'name' => 'Dériveurs', 'processingMode' => ProcessingMode::Pooled]);
        $equipment = EquipmentFactory::createOne(['category' => $category, 'name' => 'Lasers', 'unitLabels' => ['1', '2']]);
        StorageLocationFactory::createOne(['association' => $this->association, 'name' => 'Hangar']);
        DefectReportFactory::createOne(['equipment' => $equipment, 'title' => 'Voile déchirée']);
        $this->client->loginUser(UserFactory::new()->associationAdmin()->create(['association' => $this->association]));

        $crawler = $this->client->request('GET', $path);

        self::assertResponseIsSuccessful();
        $headers = $crawler->filter('main thead th')->each(static fn (Crawler $header): string => $header->text());
        $cells = $crawler->filter('main tbody tr')->reduce(static fn (Crawler $row): bool => 0 === $row->filter('[colspan]')->count() && 0 === $row->filter('th')->count());
        self::assertGreaterThan(0, $cells->count());
        $cells->each(static function (Crawler $row) use ($headers): void {
            self::assertSame($headers, $row->filter('td')->each(static fn (Crawler $cell): ?string => $cell->attr('data-label')));
        });
    }
}
