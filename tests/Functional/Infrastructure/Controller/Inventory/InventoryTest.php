<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Inventory;

use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\Inventory;
use App\Domain\Model\InventorySheetStatus;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Finite\StateMachine;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FileFormField;

final class InventoryTest extends WebTestCase
{
    private const string PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0\x1f\x15\xc4\x89\0\0\0\rIDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\0\0\0\0IEND\xaeB`\x82";

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;
    private User $user;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $this->user = UserFactory::createOne(['association' => $this->association, 'firstName' => 'Jane', 'lastName' => 'Doe']);
        $this->client->loginUser($this->user);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testStartingAnInventoryCreatesASessionOrResumesTheSessionInProgress(): void
    {
        $equipment = $this->equipment(ProcessingMode::Quantity, ['quantity' => 24]);

        $this->client->request('GET', $this->url($equipment));
        self::assertSelectorTextContains('#inventories-title + .empty', 'Aucun inventaire pour le moment.');
        $this->client->submitForm('Commencer un inventaire');

        $inventory = $this->inventoryInProgress($equipment);
        self::assertResponseRedirects($this->url($equipment, $inventory));
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Inventaire du '.$inventory->startedAt->format('d/m/Y'));
        self::assertSelectorTextContains('.page-header__context', 'En cours');

        $this->client->request('GET', $this->url($equipment));
        $this->client->submitForm('Reprendre l’inventaire');
        self::assertResponseRedirects($this->url($equipment, $inventory));
        self::assertCount(1, $this->inventories($equipment));
    }

    public function testADecommissionedEquipmentCannotBeInventoried(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual);
        $equipment->changeStateTo(new StateMachine(), EquipmentState::Decommissioned);
        self::getContainer()->get(EquipmentRepository::class)->save($equipment);

        $crawler = $this->client->request('GET', $this->url($equipment));
        self::assertCount(0, $crawler->selectButton('Commencer un inventaire'));

        $this->client->request('POST', $this->url($equipment).'/inventaires', ['_token' => 'csrf-token']);
        self::assertResponseRedirects($this->url($equipment));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Ce matériel n’a rien à inventorier.');
        self::assertSame([], $this->inventories($equipment));
    }

    public function testADraftQuantitySheetChangesNothingUntilItIsValidated(): void
    {
        $equipment = $this->equipment(ProcessingMode::Quantity, ['quantity' => 24]);
        $inventory = $this->start($equipment);

        $crawler = $this->client->request('GET', $this->url($equipment, $inventory).'/fiches/new');
        self::assertSelectorTextContains('#inventory_sheet_quantity_help', 'Quantité possédée actuellement : 24.');
        self::assertCount(0, $crawler->filter('#inventory_sheet_photo'));
        self::assertSelectorTextSame('label[for=inventory_sheet_comment]', 'Notes (facultatif)');
        $this->client->submitForm('Enregistrer en brouillon', ['inventory_sheet[quantity]' => 22, 'inventory_sheet[comment]' => 'Deux perdus.']);

        self::assertResponseRedirects($this->url($equipment, $inventory));
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'La fiche a été enregistrée en brouillon.');
        self::assertSelectorTextSame('#drafts-title', 'Brouillons 1');
        self::assertSame([['Plots', '22', 'Jane Doe', '']], $this->rows($crawler, '#drafts-title + table'));
        self::assertSelectorNotExists('#validated-title');
        self::assertSame(24, $this->reloaded($equipment)->quantity);
        self::assertSelectorTextContains('#close-title + p', 'Validez-les ou supprimez-les');

        $this->openSheet('Plots');
        $this->client->submitForm('Enregistrer et valider', ['inventory_sheet[quantity]' => 21]);
        self::assertResponseRedirects($this->url($equipment, $inventory));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'La fiche a été validée.');
        self::assertSelectorNotExists('#drafts-title');
        self::assertSame([['Plots', '21', 'Jane Doe', '']], $this->rows($this->client->getCrawler(), '#validated-title + table'));
        self::assertSame(21, $this->reloaded($equipment)->quantity);

        $this->client->submitForm('Valider l’inventaire');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'L’inventaire a été validé.');
        self::assertSelectorTextContains('.page-header__context', 'Validé');
        self::assertCount(0, $this->client->getCrawler()->selectButton('Valider l’inventaire'));
    }

    public function testAQuantityOfZeroIsRefused(): void
    {
        $equipment = $this->equipment(ProcessingMode::Quantity, ['quantity' => 24]);
        $inventory = $this->start($equipment);

        $this->client->request('GET', $this->url($equipment, $inventory).'/fiches/new');
        $this->client->submitForm('Enregistrer et valider', ['inventory_sheet[quantity]' => 0]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(24, $this->reloaded($equipment)->quantity);
    }

    public function testAPooledInventoryGoesFromUnitToUnitAndMarksTheUnitsWithoutASheetMissing(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, ['unitLabels' => ['M1', 'M2', 'M3', 'M4']]);
        [$m1, $m2, $m3, $m4] = $equipment->units();
        $equipment->applyUnitTransition(new StateMachine(), $m4->id, EquipmentState::DECOMMISSION);
        self::getContainer()->get(EquipmentRepository::class)->save($equipment);
        $inventory = $this->start($equipment);

        $crawler = $this->client->request('GET', $this->url($equipment, $inventory));
        self::assertSame(['M1', 'M2', 'M3'], $crawler->filter('#remaining-title + ul a')->each(static fn ($link): string => $link->text()));

        // The unit can change before the sheet is saved: M2 is chosen on the blank sheet of M1.
        $crawler = $this->client->clickLink('Nouvelle fiche');
        self::assertSame((string) $m1->id, $crawler->filter('#inventory_sheet_unit option[selected]')->attr('value'));
        self::assertSame(['M1', 'M2', 'M3'], $crawler->filter('#inventory_sheet_unit option')->each(static fn ($option): string => $option->text()));
        self::assertSame(['Présente', 'Hors-service', 'Manquante'], $crawler->filter('#inventory_sheet_unitResult label')->each(static fn ($label): string => $label->text()));
        $this->client->submitForm('Enregistrer et valider', [
            'inventory_sheet[unit]' => (string) $m2->id,
            'inventory_sheet[unitResult]' => 'out_of_service',
            'inventory_sheet[comment]' => 'Sangle déchirée.',
        ]);

        // After saving, a blank sheet opens on the next remaining unit.
        self::assertResponseRedirects($this->url($equipment, $inventory).'/fiches/new?unite='.$m1->id);
        $crawler = $this->client->followRedirect();
        self::assertSame(['M1', 'M3'], $crawler->filter('#inventory_sheet_unit option')->each(static fn ($option): string => $option->text()));
        $this->client->submitForm('Enregistrer en brouillon');
        self::assertResponseRedirects($this->url($equipment, $inventory).'/fiches/new?unite='.$m3->id);

        $crawler = $this->client->request('GET', $this->url($equipment, $inventory));
        // The drafts come first, in their own table: they must be validated or deleted before the closing.
        self::assertSame(
            ['drafts-title', 'validated-title'],
            $crawler->filter('#sheets-title, #drafts-title, #validated-title')->each(static fn (Crawler $title): string => (string) $title->attr('id')),
        );
        self::assertSame([['M1', 'En service', 'Jane Doe', '']], $this->rows($crawler, '#drafts-title + table'));
        self::assertSame([['M2', 'Hors-service', 'Jane Doe', '']], $this->rows($crawler, '#validated-title + table'));
        self::assertCount(0, $crawler->selectButton('Valider l’inventaire'));

        // A draft blocks the closing, even when the form is posted.
        $this->client->request('POST', $this->url($equipment, $inventory).'/close', ['_token' => 'csrf-token']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'L’inventaire contient des brouillons.');

        $this->openSheet('M1');
        $this->client->submitForm('Enregistrer et valider');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#close-title + form p', 'l’unité sans fiche passera à l’état « Manquante »');
        $this->client->submitForm('Valider l’inventaire');
        $this->client->followRedirect();

        $equipment = $this->reloaded($equipment);
        self::assertSame(
            ['M1' => 'in_service', 'M2' => 'out_of_service', 'M3' => 'missing', 'M4' => 'decommissioned'],
            array_combine(
                array_map(static fn ($unit): string => $unit->label, $equipment->units()),
                array_map(static fn ($unit): string => $unit->state->value, $equipment->units()),
            ),
        );
        $this->client->request('GET', $this->url($equipment));
        self::assertSelectorTextContains('.units tbody tr:nth-child(3) .state--missing', 'Manquante');
    }

    public function testARemainingUnitOpensItsBlankSheet(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, ['unitLabels' => ['M1', 'M2']]);
        $m2 = $equipment->units()[1];
        $inventory = $this->start($equipment);

        $this->client->request('GET', $this->url($equipment, $inventory));
        $crawler = $this->client->click($this->client->getCrawler()->filter('#remaining-title + ul a')->reduce(static fn (Crawler $a): bool => 'M2' === $a->text())->link());

        self::assertResponseIsSuccessful();
        self::assertSame((string) $m2->id, $crawler->filter('#inventory_sheet_unit option[selected]')->attr('value'));
    }

    public function testAUnitIsRecordedAsMissingInADraftThatStaysMissingWhenItIsEdited(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled, ['unitLabels' => ['M1', 'M2']]);
        [$m1, $m2] = $equipment->units();
        $equipment->applyUnitTransition(new StateMachine(), $m2->id, EquipmentState::DECLARE_MISSING);
        self::getContainer()->get(EquipmentRepository::class)->save($equipment);
        $inventory = $this->start($equipment);

        $this->client->request('GET', $this->url($equipment, $inventory).'/fiches/new?unite='.$m1->id);
        $this->client->submitForm('Enregistrer en brouillon', ['inventory_sheet[unitResult]' => 'missing', 'inventory_sheet[comment]' => 'Pas dans le local.']);
        $this->client->followRedirect();
        // M2 is already missing: its sheet records the same state.
        $this->client->submitForm('Enregistrer et valider', ['inventory_sheet[unitResult]' => 'missing']);
        $crawler = $this->client->followRedirect();
        self::assertSame([['M1', 'Manquante', 'Jane Doe', '']], $this->rows($crawler, '#drafts-title + table'));
        self::assertSame([['M2', 'Manquante', 'Jane Doe', '']], $this->rows($crawler, '#validated-title + table'));
        self::assertSame(EquipmentState::InService, $this->reloaded($equipment)->unit($m1->id)->state);

        $crawler = $this->openSheet('M1');
        self::assertSame('missing', $crawler->filter('#inventory_sheet_unitResult input[checked]')->attr('value'));
        $this->client->submitForm('Enregistrer et valider');

        $equipment = $this->reloaded($equipment);
        self::assertSame([EquipmentState::Missing, EquipmentState::Missing], [$equipment->unit($m1->id)->state, $equipment->unit($m2->id)->state]);
    }

    public function testAUnitThatNoTransitionTakesOutOfServiceIsRefused(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled);
        $unit = $equipment->addUnit('M1', EquipmentState::Planned);
        self::getContainer()->get(EquipmentRepository::class)->save($equipment);
        $inventory = $this->start($equipment);

        $this->client->request('GET', $this->url($equipment, $inventory).'/fiches/new');
        $this->client->submitForm('Enregistrer en brouillon', ['inventory_sheet[unitResult]' => 'out_of_service']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name=inventory_sheet]', 'Ce changement d’état n’est pas possible depuis l’état actuel.');
        self::assertSame(EquipmentState::Planned, $this->reloaded($equipment)->unit($unit->id)->state);
        self::assertSame([], $this->inventories($equipment)[0]->sheets());
    }

    public function testAnIndividualSheetChangesTheStateAndKeepsAPhotoForTheMembersOnly(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual, ['name' => 'Minibus']);
        $inventory = $this->start($equipment);

        $crawler = $this->client->request('GET', $this->url($equipment, $inventory).'/fiches/new');
        self::assertSame(
            ['En service', 'Hors-service', 'En maintenance', 'Manquante', 'Décommissionné'],
            $crawler->filter('#inventory_sheet_state label')->each(static fn ($label): string => $label->text()),
        );
        self::assertSame(
            ['state state--available', 'state state--repair', 'state state--out', 'state state--missing', 'state state--retired'],
            $crawler->filter('#inventory_sheet_state .choice .state')->each(static fn ($tag): ?string => $tag->attr('class')),
            'Each state choice shows the band of its state.',
        );
        $form = $crawler->selectButton('Enregistrer et valider')->form([
            'inventory_sheet[state]' => 'in_maintenance',
            'inventory_sheet[comment]' => 'Pneu crevé.',
        ]);
        $photo = $form['inventory_sheet[photo]'];
        \assert($photo instanceof FileFormField);
        $photo->upload($this->photoFile());
        $this->client->submit($form);
        $this->client->followRedirect();

        self::assertSame(EquipmentState::InMaintenance, $this->reloaded($equipment)->state);
        $sheet = $this->inventories($equipment)[0]->sheets()[0];
        self::assertSame(InventorySheetStatus::Validated, $sheet->status);
        self::assertSame((string) $this->association->id.'/'.$equipment->id.'/'.$sheet->id.'.png', $sheet->photoPath);

        // A validated sheet is read only, and shows its photo.
        $crawler = $this->openSheet('Minibus');
        self::assertCount(0, $crawler->filter('form[name=inventory_sheet]'));
        self::assertSelectorTextContains('.plate', 'Pneu crevé.');
        $photoUrl = $this->url($equipment, $inventory).'/fiches/'.$sheet->id.'/photo';
        self::assertSame($photoUrl, $crawler->filter('img.inventory-photo')->attr('src'));

        $this->client->request('GET', $photoUrl);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame(self::PNG, $this->client->getInternalResponse()->getContent());

        // A member of another association is refused, even with the URL.
        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne()]));
        $this->client->request('GET', $photoUrl);
        self::assertResponseStatusCodeSame(403);

        // Without a session, the visitor is sent to the login page.
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $photoUrl);
        self::assertResponseRedirects('/login');
    }

    public function testAPhotoThatIsNotAnImageIsRefused(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual);
        $inventory = $this->start($equipment);
        $path = tempnam(sys_get_temp_dir(), 'photo').'.txt';
        file_put_contents($path, 'not an image');

        $crawler = $this->client->request('GET', $this->url($equipment, $inventory).'/fiches/new');
        $form = $crawler->selectButton('Enregistrer en brouillon')->form();
        $photo = $form['inventory_sheet[photo]'];
        \assert($photo instanceof FileFormField);
        $photo->upload($path);
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name=inventory_sheet]', 'Envoyez une photo au format JPEG, PNG, WebP ou HEIC.');
    }

    public function testAPhotoOfMoreThan10MbIsRefused(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual);
        $inventory = $this->start($equipment);
        $path = tempnam(sys_get_temp_dir(), 'photo').'.png';
        // PHP accepts up to 32 MB (app.ini): the validator of the form enforces 10 MB.
        file_put_contents($path, self::PNG.str_repeat("\0", 11_000_000));

        $crawler = $this->client->request('GET', $this->url($equipment, $inventory).'/fiches/new');
        $form = $crawler->selectButton('Enregistrer en brouillon')->form();
        $photo = $form['inventory_sheet[photo]'];
        \assert($photo instanceof FileFormField);
        $photo->upload($path);
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name=inventory_sheet]', '10 MB');
        self::assertSame([], $this->inventories($equipment)[0]->sheets());
    }

    public function testADraftIsDeleted(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual, ['name' => 'Minibus']);
        $inventory = $this->start($equipment);
        $this->client->request('GET', $this->url($equipment, $inventory).'/fiches/new');
        $this->client->submitForm('Enregistrer en brouillon');
        $this->client->followRedirect();

        $this->openSheet('Minibus');
        $this->client->submitForm('Supprimer le brouillon');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash-success', 'Le brouillon a été supprimé.');
        self::assertSelectorTextContains('#sheets-title + .empty', 'Aucune fiche pour le moment.');
    }

    public function testTheSessionsAreListedOnTheEquipmentPage(): void
    {
        $equipment = $this->equipment(ProcessingMode::Quantity, ['quantity' => 24]);
        $inventory = $this->start($equipment);
        $this->client->request('GET', $this->url($equipment, $inventory));
        $this->client->submitForm('Valider l’inventaire');

        $crawler = $this->client->request('GET', $this->url($equipment));

        $rows = $this->rows($crawler, '#inventories-title + table');
        self::assertCount(1, $rows);
        self::assertSame(['Validé', '0'], [$rows[0][1], $rows[0][3]]);
        self::assertSelectorExists('button:contains("Commencer un inventaire")');
    }

    public function testTheSessionsOfAnotherAssociationOrEquipmentAreNotFound(): void
    {
        $equipment = $this->equipment(ProcessingMode::Quantity);
        $other = $this->equipment(ProcessingMode::Quantity);
        $inventory = $this->start($equipment);
        $foreign = EquipmentFactory::createOne(['category' => CategoryFactory::new(['association' => AssociationFactory::new(), 'processingMode' => ProcessingMode::Quantity])]);
        $foreignInventory = Inventory::start($foreign, null);
        self::getContainer()->get(InventoryRepository::class)->save($foreignInventory);

        $this->client->request('GET', $this->url($other, $inventory));
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', $this->url($other, $inventory).'/fiches/new');
        self::assertResponseStatusCodeSame(404);
        // The pages of another association are refused by AssociationVoter.
        $this->client->request('GET', $this->url($foreign, $foreignInventory));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->url($foreign).'/inventaires', ['_token' => 'csrf-token']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->url($foreign, $foreignInventory).'/close', ['_token' => 'csrf-token']);
        self::assertResponseStatusCodeSame(403);
        // Its session, under the slug of the association of the user, is not found.
        $this->client->request('GET', '/'.$this->association->slug->value.'/materiel/'.$foreign->id.'/inventaires/'.$foreignInventory->id);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/'.$this->association->slug->value.'/materiel/'.$foreign->id.'/inventaires', ['_token' => 'csrf-token']);
        self::assertResponseStatusCodeSame(404);
        self::assertTrue(self::getContainer()->get(InventoryRepository::class)->get($foreign->association->id, $foreignInventory->id)->isInProgress());
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function equipment(ProcessingMode $processingMode, array $attributes = []): Equipment
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'name' => 'Catégorie', 'processingMode' => $processingMode]);

        return EquipmentFactory::createOne($attributes + ['category' => $category, 'name' => 'Plots']);
    }

    private function start(Equipment $equipment): Inventory
    {
        $inventory = Inventory::start($equipment, $this->user);
        self::getContainer()->get(InventoryRepository::class)->save($inventory);

        return $inventory;
    }

    private function inventoryInProgress(Equipment $equipment): Inventory
    {
        return self::getContainer()->get(InventoryRepository::class)->findInProgress($this->association->id, $equipment->id)
            ?? throw new \LogicException('No session in progress.');
    }

    /**
     * @return list<Inventory>
     */
    private function inventories(Equipment $equipment): array
    {
        $this->em->clear();

        return self::getContainer()->get(InventoryRepository::class)->listByEquipment($equipment->association->id, $equipment->id);
    }

    private function reloaded(Equipment $equipment): Equipment
    {
        $this->em->clear();

        return self::getContainer()->get(EquipmentRepository::class)->get($equipment->association->id, $equipment->id);
    }

    /**
     * @return list<list<string>>
     */
    private function rows(Crawler $crawler, string $table): array
    {
        return $crawler->filter($table.' tbody tr')->each(
            static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => $cell->text()),
        );
    }

    /**
     * Follows the link of a sheet in the table of the session page.
     */
    private function openSheet(string $item): Crawler
    {
        $link = $this->client->getCrawler()->filter('#drafts-title + table tbody a, #validated-title + table tbody a')->reduce(static fn (Crawler $a): bool => $item === $a->text());

        return $this->client->click($link->link());
    }

    private function photoFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'photo').'.png';
        file_put_contents($path, self::PNG);

        return $path;
    }

    private function url(Equipment $equipment, ?Inventory $inventory = null): string
    {
        $url = '/'.$equipment->association->slug->value.'/materiel/'.$equipment->id;

        return null === $inventory ? $url : $url.'/inventaires/'.$inventory->id;
    }
}
