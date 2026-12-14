<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Mercure;

use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\Inventory;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\InventoryRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Tests\Support\TestHub;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\DataCollector\LoggerDataCollector;
use Symfony\Component\Mercure\Update;
use Symfony\Component\VarDumper\Cloner\Data;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * The changes of a session are published after the commit (ADR 0022). These tests can't run in the rollback
 * transaction of the other tests, because the hub would never see a commit: they rebuild the database (ADR 0023).
 */
#[ResetDatabase]
final class InventoryUpdatesTest extends WebTestCase
{
    private KernelBrowser $client;
    private Association $association;
    private TestHub $hub;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the test hub keeps the updates of every request.
        $this->client->disableReboot();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));
        $this->hub = TestHub::in(self::getContainer());
    }

    /**
     * The data of these tests is committed: deleting the association deletes the rest (ON DELETE CASCADE, ADR 0003), so
     * that the next test classes start from an empty database.
     */
    protected function tearDown(): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->delete('association', ['id' => (string) $this->association->id]);
        parent::tearDown();
    }

    public function testEveryChangeOfASessionIsAPrivateSignalOnTheSessionAndOnTheListOfSessions(): void
    {
        $equipment = $this->pooled();
        $this->client->request('GET', $this->url($equipment));
        $this->client->submitForm('Commencer un inventaire');
        $inventory = $this->inventory($equipment);
        $session = $this->url($equipment, $inventory);

        $this->client->request('GET', $session);
        $this->client->clickLink('Nouvelle fiche');
        $this->client->submitForm('Enregistrer en brouillon');
        $this->client->followRedirect();
        $this->client->submitForm('Enregistrer en brouillon');
        $this->openSheet($session, 'M1');
        $this->client->submitForm('Enregistrer et valider');
        $this->openSheet($session, 'M2');
        $this->client->submitForm('Supprimer le brouillon');
        $this->client->request('GET', $session);
        $this->client->submitForm('Valider l’inventaire');

        $updates = $this->inventoryUpdates();
        self::assertSame(
            ['inventory.created', 'inventory_sheet.created', 'inventory_sheet.created', 'inventory_sheet.changed', 'inventory_sheet.deleted', 'inventory.changed'],
            array_map(static fn (Update $update): string => self::data($update)['type'], $updates),
        );
        $base = 'http://localhost/associations/'.$this->association->id.'/inventories';
        foreach ($updates as $update) {
            self::assertTrue($update->isPrivate());
            self::assertSame([$base.'/'.$inventory->id, $base], $update->getTopics());
            self::assertSame((string) $inventory->id, self::data($update)['inventory']);
        }
        // An update carries ids only: no text, no personal data.
        self::assertSame(['type', 'association', 'inventory', 'sheet'], array_keys(self::data($updates[1])));
    }

    public function testAHubThatIsDownDoesNotFailTheChangeAndIsLogged(): void
    {
        $equipment = $this->pooled();
        $this->hub->goDown();

        $this->client->request('GET', $this->url($equipment));
        $this->client->enableProfiler();
        $this->client->submitForm('Commencer un inventaire');

        self::assertResponseRedirects();
        $this->inventory($equipment);
        $collector = $this->client->getProfile() ?: throw new \LogicException('The profiler is disabled.');
        $logger = $collector->getCollector('logger');
        self::assertInstanceOf(LoggerDataCollector::class, $logger);
        $errors = [];
        foreach ($logger->getProcessedLogs() as $log) {
            if (\is_array($log) && 'ERROR' === $log['priorityName']) {
                $errors[] = $log;
            }
        }
        self::assertCount(1, $errors);
        $message = $errors[0]['message'];
        self::assertInstanceOf(Data::class, $message);
        self::assertSame('The live update "{type}" cannot be published: {error}', (string) $message);
        $context = $errors[0]['context'];
        self::assertInstanceOf(Data::class, $context);
        self::assertSame(
            ['type' => 'inventory.created', 'error' => 'RuntimeException: The hub is down.'],
            array_intersect_key((array) $context->getValue(true), ['type' => true, 'error' => true]),
        );
    }

    private function pooled(): Equipment
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]);

        return EquipmentFactory::createOne(['category' => $category, 'name' => 'Gilets', 'unitLabels' => ['M1', 'M2']]);
    }

    private function inventory(Equipment $equipment): Inventory
    {
        return self::getContainer()->get(InventoryRepository::class)->findInProgress($this->association->id, $equipment->id)
            ?? throw new \LogicException('No session in progress.');
    }

    private function openSheet(string $session, string $item): void
    {
        $crawler = $this->client->request('GET', $session);
        $link = $crawler->filter('#drafts-title + table tbody a')->reduce(static fn (Crawler $a): bool => $item === $a->text());
        $this->client->click($link->link());
    }

    /**
     * @return list<Update>
     */
    private function inventoryUpdates(): array
    {
        return array_values(array_filter(
            $this->hub->updates(),
            static fn (Update $update): bool => str_starts_with(self::data($update)['type'], 'inventory'),
        ));
    }

    /**
     * @return array<string, string>
     */
    private static function data(Update $update): array
    {
        /** @var array<string, string> $decoded */
        $decoded = json_decode($update->getData(), true, flags: \JSON_THROW_ON_ERROR);

        return $decoded;
    }

    private function url(Equipment $equipment, ?Inventory $inventory = null): string
    {
        $url = '/club-de-voile/materiel/'.$equipment->id;

        return null === $inventory ? $url : $url.'/inventaires/'.$inventory->id;
    }
}
