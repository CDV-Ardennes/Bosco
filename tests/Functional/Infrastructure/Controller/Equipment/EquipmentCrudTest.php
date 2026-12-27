<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Equipment;

use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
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
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

final class EquipmentCrudTest extends WebTestCase
{
    use ClockSensitiveTrait;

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
        $this->user = UserFactory::createOne(['association' => $this->association]);
        $this->client->loginUser($this->user);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItListsTheEquipmentOfTheAssociationOnly(): void
    {
        $this->equipment($this->category('Plots', ProcessingMode::Quantity), 'Plots orange', ['quantity' => 24]);
        $this->equipment($this->category('Gilets', ProcessingMode::Pooled), 'Gilets 50 N', ['unitLabels' => ['M1', 'M2']]);
        $this->equipment($this->category('Minibus', ProcessingMode::Individual), 'Minibus', ['state' => EquipmentState::Planned]);
        EquipmentFactory::createOne(['category' => CategoryFactory::new(['association' => AssociationFactory::new()]), 'name' => 'Balles']);

        $crawler = $this->client->request('GET', $this->url('/materiel'));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Matériel');
        self::assertSame(
            [
                ['Gilets 50 N', 'Gilets', 'En service (2)', '2 unités', 'Non renseigné'],
                ['Minibus', 'Minibus', 'Prévu', '1', 'Non renseigné'],
                ['Plots orange', 'Plots', 'En service', '24', 'Non renseigné'],
            ],
            $crawler->filter('tbody tr')->each(static fn ($row): array => $row->filter('td')->each(static fn ($cell): string => $cell->text())),
        );
    }

    public function testItListsTheEquipmentOfOneCategory(): void
    {
        $plots = $this->category('Plots', ProcessingMode::Quantity);
        $this->equipment($plots, 'Plots orange');
        $this->equipment($this->category('Minibus', ProcessingMode::Individual), 'Minibus');

        $crawler = $this->client->request('GET', $this->url('/materiel/categorie/'.$plots->id));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Matériel : Plots');
        self::assertSame(['Plots orange'], $crawler->filter('tbody tr td:first-child')->each(static fn ($cell): string => $cell->text()));

        $other = CategoryFactory::createOne(['association' => AssociationFactory::createOne()]);
        $this->client->request('GET', $this->url('/materiel/categorie/'.$other->id));
        self::assertResponseStatusCodeSame(404);
    }

    public function testItSaysWhenTheAssociationHasNoEquipment(): void
    {
        $this->client->request('GET', $this->url('/materiel'));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.empty', 'Aucun matériel pour le moment.');
    }

    public function testTheCreationStartsWithTheChoiceOfTheCategory(): void
    {
        $this->category('Plots', ProcessingMode::Quantity);
        CategoryFactory::createOne(['association' => AssociationFactory::createOne(), 'name' => 'Balles']);

        $crawler = $this->client->request('GET', $this->url('/materiel/new'));

        self::assertResponseIsSuccessful();
        self::assertSame([['Plots', 'Quantité']], $crawler->filter('tbody tr')->each(
            static fn ($row): array => $row->filter('td')->each(static fn ($cell): string => $cell->text()),
        ));
        $this->client->clickLink('Plots');
        self::assertSelectorTextSame('h1', 'Nouveau matériel');
    }

    public function testItCreatesAQuantityEquipment(): void
    {
        self::mockTime('2026-12-11 10:00:00');
        $category = $this->category('Plots', ProcessingMode::Quantity);
        $shed = StorageLocationFactory::createOne(['association' => $this->association, 'name' => 'Hangar']);

        $crawler = $this->client->request('GET', $this->url('/materiel/new/'.$category->id));
        self::assertSame('2026-12-11', $crawler->filter('#equipment_inventoryEntryDate')->attr('value'));
        self::assertSame(['Prévu', 'En service', 'Manquante', 'Hors-service'], $crawler->filter('#equipment_state label')->each(static fn ($label): string => $label->text()));
        self::assertCount(0, $crawler->filter('#equipment_serialNumber'));

        $this->client->submitForm('Enregistrer', [
            'equipment[name]' => ' Plots orange ',
            'equipment[inventoryEntryDate]' => '2024-03-15',
            'equipment[quantity]' => '24',
            'equipment[state]' => 'planned',
            'equipment[manufacturingYear]' => '2022',
            'equipment[priceAtArrival]' => '19,90',
            'equipment[yearlyDecrease]' => '12,5',
            'equipment[estimatedReplacementPrice]' => '24,90',
            'equipment[storageLocation]' => (string) $shed->id,
            'equipment[locationDetail]' => ' Rack 01 ',
            'equipment[internalReference]' => 'PLT-01',
            'equipment[notes]' => 'Orange fluo',
        ]);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Plots orange');
        self::assertSelectorTextContains('.flash-success', 'Le matériel a été créé.');
        self::assertSelectorTextContains('.state', 'Prévu');
        self::assertSelectorTextContains('dl', '24');
        self::assertSelectorTextContains('dl', '19,90');
        self::assertSelectorTextContains('dl', '12,5');
        self::assertSelectorTextContains('dl', '24,90');

        $equipment = $this->onlyEquipment();
        self::assertSame('Plots orange', $equipment->name);
        self::assertEquals(new \DateTimeImmutable('2024-03-15'), $equipment->inventoryEntryDate);
        self::assertSame(24, $equipment->quantity);
        self::assertSame(EquipmentState::Planned, $equipment->state);
        self::assertSame('2022', $equipment->manufacturingYear?->value);
        self::assertSame(1990, $equipment->priceAtArrival);
        self::assertSame('12.50', $equipment->yearlyDecrease?->value);
        self::assertSame(2490, $equipment->estimatedReplacementPrice);
        self::assertSame('Hangar', $equipment->storageLocation?->name);
        self::assertSame('Rack 01', $equipment->locationDetail);
        self::assertSame('PLT-01', $equipment->internalReference);
        self::assertSame('Orange fluo', $equipment->notes);
    }

    public function testAnEquipmentStartsOutOfServiceWithAStatusComment(): void
    {
        $category = $this->category('Mobilier', ProcessingMode::Quantity);

        $this->client->request('GET', $this->url('/materiel/new/'.$category->id));
        $this->client->submitForm('Enregistrer', [
            'equipment[name]' => 'Frigo de bar',
            'equipment[quantity]' => '2',
            'equipment[state]' => 'in_service',
            'equipment[statusComment]' => 'Ne refroidit plus',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#equipment_statusComment_error1', 'Seul un matériel hors-service à sa création prend un commentaire d’état.');

        $this->client->submitForm('Enregistrer', ['equipment[state]' => 'out_of_service']);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.state', 'Hors-service');
        self::assertSelectorTextSame('.status-comment', 'Commentaire d’état : Ne refroidit plus');
        self::assertSame([EquipmentState::OutOfService, 'Ne refroidit plus'], [$this->onlyEquipment()->state, $this->onlyEquipment()->statusComment]);
    }

    public function testItCreatesAPooledEquipmentWithoutState(): void
    {
        $category = $this->category('Gilets', ProcessingMode::Pooled);

        $crawler = $this->client->request('GET', $this->url('/materiel/new/'.$category->id));
        self::assertCount(0, $crawler->filter('#equipment_state'));
        self::assertCount(0, $crawler->filter('#equipment_quantity'));

        $this->client->submitForm('Enregistrer', [
            'equipment[name]' => 'Gilets 50 N',
            'equipment[inventoryEntryDate]' => '2024-03-15',
        ]);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Aucune unité pour le moment.');
        self::assertNull($this->onlyEquipment()->state);
    }

    public function testItCreatesAnIndividualEquipmentWithASerialNumber(): void
    {
        $category = $this->category('Minibus', ProcessingMode::Individual);

        $crawler = $this->client->request('GET', $this->url('/materiel/new/'.$category->id));
        self::assertCount(0, $crawler->filter('#equipment_quantity'));

        $this->client->submitForm('Enregistrer', [
            'equipment[name]' => 'Minibus 9 places',
            'equipment[inventoryEntryDate]' => '2024-03-15',
            'equipment[serialNumber]' => 'AB-123-CD',
        ]);

        self::assertResponseRedirects();
        $equipment = $this->onlyEquipment();
        self::assertSame('AB-123-CD', $equipment->serialNumber);
        self::assertSame(EquipmentState::InService, $equipment->state);
    }

    public function testItRejectsAnInvalidForm(): void
    {
        self::mockTime('2026-12-11 10:00:00');
        $category = $this->category('Plots', ProcessingMode::Quantity);

        $this->client->request('GET', $this->url('/materiel/new/'.$category->id));
        $this->client->submitForm('Enregistrer', [
            'equipment[name]' => ' ',
            'equipment[inventoryEntryDate]' => '',
            'equipment[quantity]' => '0',
            'equipment[manufacturingYear]' => '2030',
            'equipment[priceAtArrival]' => '-5',
            'equipment[yearlyDecrease]' => '12,345',
            'equipment[estimatedReplacementPrice]' => '-1',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Cette valeur ne doit pas être vide.');
        self::assertSelectorTextContains('body', 'Saisissez la date d’entrée à l’inventaire.');
        self::assertSelectorTextContains('body', 'Année de fabrication invalide.');
        self::assertSelectorTextContains('body', 'Cette valeur doit être strictement positive.');
        self::assertSelectorTextContains('#equipment_priceAtArrival_error1', 'Cette valeur doit être supérieure ou égale à zéro.');
        self::assertSelectorTextContains('#equipment_estimatedReplacementPrice_error1', 'Cette valeur doit être supérieure ou égale à zéro.');
        self::assertSelectorTextContains('#equipment_yearlyDecrease_error1', 'Entrez un pourcentage de 0 à 100, avec deux décimales au plus.');
        self::assertSame([], $this->repository()->listByAssociation($this->association->id));
    }

    public function testACategoryOfAnotherAssociationCannotReceiveEquipment(): void
    {
        $other = CategoryFactory::createOne(['association' => AssociationFactory::createOne()]);

        $this->client->request('GET', $this->url('/materiel/new/'.$other->id));

        self::assertResponseStatusCodeSame(404);
    }

    public function testItUpdatesAQuantityEquipment(): void
    {
        $equipment = $this->equipment($this->category('Plots', ProcessingMode::Quantity), 'Plots', ['quantity' => 24]);

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id.'/edit'));
        self::assertCount(0, $crawler->filter('#equipment_state'), 'The state changes with a transition, not with the form.');
        $this->client->submitForm('Enregistrer', [
            'equipment[name]' => 'Plots orange',
            'equipment[quantity]' => '30',
            'equipment[storageLocation]' => '',
        ]);

        self::assertResponseRedirects($this->url('/materiel/'.$equipment->id));
        $this->em->clear();
        $updated = $this->repository()->get($this->association->id, $equipment->id);
        self::assertSame('Plots orange', $updated->name);
        self::assertSame(30, $updated->quantity);
        self::assertSame(EquipmentState::InService, $updated->state);
    }

    public function testItUpdatesThePricesOfAnEquipment(): void
    {
        $equipment = $this->equipment($this->category('Bateaux', ProcessingMode::Individual), 'Laser', [
            'priceAtArrival' => 750_000,
            'yearlyDecrease' => '8',
            'estimatedReplacementPrice' => 1_050_000,
        ]);

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id.'/edit'));
        self::assertSame('8,00', $crawler->filter('#equipment_yearlyDecrease')->attr('value'));
        $this->client->submitForm('Enregistrer', [
            'equipment[priceAtArrival]' => '',
            'equipment[yearlyDecrease]' => '100',
            'equipment[estimatedReplacementPrice]' => '',
        ]);
        self::assertResponseRedirects();
        $this->em->clear();
        $updated = $this->repository()->get($this->association->id, $equipment->id);
        self::assertNull($updated->priceAtArrival);
        self::assertSame(10000, $updated->yearlyDecrease?->hundredths);
        self::assertNull($updated->estimatedReplacementPrice);

        $this->client->request('GET', $this->url('/materiel/'.$equipment->id.'/edit'));
        $this->client->submitForm('Enregistrer', ['equipment[yearlyDecrease]' => '100,01']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#equipment_yearlyDecrease_error1', 'Entrez un pourcentage de 0 à 100, avec deux décimales au plus.');

        $this->client->request('GET', $this->url('/materiel/'.$equipment->id.'/edit'));
        $this->client->submitForm('Enregistrer', ['equipment[yearlyDecrease]' => '']);
        self::assertResponseRedirects();
        $this->em->clear();
        self::assertNull($this->repository()->get($this->association->id, $equipment->id)->yearlyDecrease);
    }

    public function testTheEquipmentPageShowsThePricesToEveryMember(): void
    {
        $equipment = $this->equipment($this->category('Bateaux', ProcessingMode::Individual), 'Laser', [
            'priceAtArrival' => 750_000,
            'yearlyDecrease' => '8',
            'estimatedReplacementPrice' => 1_050_000,
        ]);

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id));

        $details = array_combine(
            $crawler->filter('dl.plate dt')->each(static fn ($term): string => $term->text()),
            $crawler->filter('dl.plate dd')->each(static fn ($value): string => $value->text()),
        );
        self::assertSame("7\u{202f}500,00\u{a0}€", $details['Prix à l’arrivée (€)']);
        self::assertSame("8\u{a0}%", $details['Dégressivité par an (%)']);
        self::assertSame("10\u{202f}500,00\u{a0}€", $details['Prix de remplacement estimé (€)']);
    }

    public function testItUpdatesTheSerialNumberOfAnIndividualEquipment(): void
    {
        $equipment = $this->equipment($this->category('Minibus', ProcessingMode::Individual), 'Minibus', ['serialNumber' => 'AB-123-CD']);

        $this->client->request('GET', $this->url('/materiel/'.$equipment->id.'/edit'));
        $this->client->submitForm('Enregistrer', ['equipment[serialNumber]' => 'EF-456-GH']);

        self::assertResponseRedirects();
        $this->em->clear();
        self::assertSame('EF-456-GH', $this->repository()->get($this->association->id, $equipment->id)->serialNumber);
    }

    public function testItDeletesAnEquipment(): void
    {
        $equipment = $this->equipment($this->category('Gilets', ProcessingMode::Pooled), 'Gilets', ['unitLabels' => ['M1']]);

        $this->client->request('GET', $this->url('/materiel/'.$equipment->id));
        $this->client->submitForm('Supprimer');

        self::assertResponseRedirects($this->url('/materiel'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Le matériel a été supprimé.');
        self::assertSame([], $this->repository()->listByAssociation($this->association->id));
    }

    public function testItAppliesTheTransitionsOfTheLifecycle(): void
    {
        $equipment = $this->equipment($this->category('Minibus', ProcessingMode::Individual), 'Minibus', ['state' => EquipmentState::Planned]);

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id));
        self::assertSame(['Mettre en service', 'Déclarer manquante', 'Décommissionner'], $this->transitionButtons($crawler));

        $this->client->submitForm('Mettre en service');
        self::assertResponseRedirects($this->url('/materiel/'.$equipment->id));
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'L’état du matériel a été modifié.');
        self::assertSelectorTextSame('#state-title + p .state', 'En service');
        self::assertSame(['Mettre hors-service', 'Envoyer en maintenance', 'Déclarer manquante', 'Décommissionner'], $this->transitionButtons($crawler));

        $this->client->submitForm('Décommissionner');
        $this->client->followRedirect();
        self::assertSelectorTextSame('#state-title + p .state', 'Décommissionné');
        self::assertSelectorTextContains('body', 'Aucun changement d’état possible.');
    }

    public function testATransitionToMaintenanceTakesAStatusComment(): void
    {
        $equipment = $this->equipment($this->category('Bateaux moteur', ProcessingMode::Individual), 'Newmatic 360', ['state' => EquipmentState::InService]);

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id));
        $dialog = $crawler->filter('form[action$="/transitions/send_to_maintenance"] dialog');
        self::assertSame('Envoyer en maintenance', $dialog->filter('.dialog__title')->text());
        self::assertSame('Commentaire d’état (facultatif)', $dialog->filter('label')->text());
        self::assertCount(0, $crawler->filter('form[action$="/transitions/declare_missing"] dialog'), 'Only the transitions to maintenance and out of service take a comment.');

        $this->client->submitForm('Envoyer en maintenance', ['statusComment' => 'Je resserre la vis de la barre.']);
        $this->client->followRedirect();
        self::assertSelectorTextSame('#state-title + p .state', 'En maintenance');
        self::assertSelectorTextSame('.status-comment', 'Commentaire d’état : Je resserre la vis de la barre.');
        $this->em->clear();
        self::assertSame('Je resserre la vis de la barre.', $this->repository()->get($this->association->id, $equipment->id)->statusComment);
        self::assertSame(
            ['action' => 'equipment.changed', 'target_id' => (string) $equipment->id, 'changes' => '{"state": ["in_service", "in_maintenance"], "status_comment": [null, "Je resserre la vis de la barre."]}'],
            array_last($this->entriesOfTheUser()),
            'The audit log keeps the comment.',
        );

        $this->client->submitForm('Remettre en service');
        $this->client->followRedirect();
        self::assertSelectorNotExists('.status-comment');
    }

    public function testATransitionWithoutJavaScriptPostsAnEmptyStatusComment(): void
    {
        $equipment = $this->equipment($this->category('Bateaux moteur', ProcessingMode::Individual), 'Newmatic 360', ['state' => EquipmentState::InService]);
        $this->client->request('GET', $this->url('/materiel/'.$equipment->id));

        $this->client->submitForm('Mettre hors-service');

        $this->client->followRedirect();
        self::assertSelectorTextSame('#state-title + p .state', 'Hors-service');
        self::assertSelectorNotExists('.status-comment');
    }

    public function testAUnitShowsItsStatusComment(): void
    {
        $equipment = $this->equipment($this->category('Gilets', ProcessingMode::Pooled), 'Gilets', ['unitLabels' => ['M1', 'M2']]);
        $unit = $equipment->unitByLabel('M1');
        $this->client->request('GET', $this->url('/materiel/'.$equipment->id));

        $this->client->request('POST', $this->url('/materiel/'.$equipment->id.'/units/'.$unit->id.'/transitions/put_out_of_service'), ['_token' => 'csrf-token', 'statusComment' => 'Clips HS.']);

        $crawler = $this->client->followRedirect();
        self::assertSame(['Commentaire d’état : Clips HS.'], $crawler->filter('.units .status-comment')->each(static fn ($comment): string => $comment->text()));
        self::assertSame('Mettre hors-service : unité M2', $crawler->filter('form[action*="/transitions/put_out_of_service"] .dialog__title')->eq(0)->text());
    }

    public function testItRefusesAStatusCommentOnAnotherTransition(): void
    {
        $equipment = $this->equipment($this->category('Minibus', ProcessingMode::Individual), 'Minibus', ['state' => EquipmentState::Planned]);
        $this->client->request('GET', $this->url('/materiel/'.$equipment->id));

        $this->client->request('POST', $this->url('/materiel/'.$equipment->id.'/transitions/commission'), ['_token' => 'csrf-token', 'statusComment' => 'Livré.']);

        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Ce changement d’état n’est pas possible depuis l’état actuel.');
        $this->em->clear();
        self::assertSame(EquipmentState::Planned, $this->repository()->get($this->association->id, $equipment->id)->state);
    }

    public function testItRefusesATransitionThatTheStateDoesNotAllow(): void
    {
        $equipment = $this->equipment($this->category('Minibus', ProcessingMode::Individual), 'Minibus', ['state' => EquipmentState::Planned]);
        $this->client->request('GET', $this->url('/materiel/'.$equipment->id));

        foreach (['return_to_service', 'unknown'] as $transition) {
            $this->client->request('POST', $this->url('/materiel/'.$equipment->id.'/transitions/'.$transition), ['_token' => 'csrf-token']);

            self::assertResponseRedirects($this->url('/materiel/'.$equipment->id));
            $this->client->followRedirect();
            self::assertSelectorTextContains('.flash-error', 'Ce changement d’état n’est pas possible depuis l’état actuel.');
        }
        $this->em->clear();
        self::assertSame(EquipmentState::Planned, $this->repository()->get($this->association->id, $equipment->id)->state);
    }

    public function testItRefusesATransitionWithoutAValidCsrfToken(): void
    {
        $equipment = $this->equipment($this->category('Minibus', ProcessingMode::Individual), 'Minibus', ['state' => EquipmentState::Planned]);

        $this->client->request('POST', $this->url('/materiel/'.$equipment->id.'/transitions/commission'), ['_token' => 'csrf-token']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testItManagesTheUnitsOfAPooledEquipment(): void
    {
        $equipment = $this->equipment($this->category('Gilets', ProcessingMode::Pooled), 'Gilets');

        $this->client->request('GET', $this->url('/materiel/'.$equipment->id));
        $this->client->submitForm('Ajouter l’unité', ['equipment_unit[label]' => ' M2 ']);
        self::assertResponseRedirects($this->url('/materiel/'.$equipment->id));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'L’unité a été ajoutée.');

        $this->client->submitForm('Ajouter l’unité', ['equipment_unit[label]' => 'M1', 'equipment_unit[state]' => 'planned', 'equipment_unit[priceAtArrival]' => '45']);
        $crawler = $this->client->followRedirect();
        self::assertSame(
            [['M1', 'Prévu', "45,00\u{a0}€"], ['M2', 'En service', 'Prix du matériel']],
            $crawler->filter('table.units tbody tr')->each(static fn ($row): array => [$row->filter('td')->eq(0)->text(), $row->filter('td')->eq(1)->text(), $row->filter('td')->eq(2)->text()]),
        );
        /** @var list<string> $codes */
        $codes = $this->em->getConnection()->fetchFirstColumn('SELECT short_code FROM equipment_unit WHERE equipment_id = ?', [(string) $equipment->id]);
        self::assertCount(2, array_unique($codes), 'Each unit gets its own short code (ADR 0029).');
        foreach ($codes as $code) {
            self::assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{6}$/', $code);
        }

        $this->client->submitForm('Ajouter l’unité', ['equipment_unit[label]' => 'M3', 'equipment_unit[priceAtArrival]' => '-1']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#equipment_unit_priceAtArrival_error1', 'Cette valeur doit être supérieure ou égale à zéro.');

        $this->client->submitForm('Ajouter l’unité', ['equipment_unit[label]' => 'm2']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Ce matériel a déjà une unité avec cet identifiant.');

        $this->em->clear();
        $m2 = $this->repository()->get($this->association->id, $equipment->id)->units()[1];
        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id));
        $this->client->submit($crawler->filter('form[action$="/units/'.$m2->id.'/transitions/put_out_of_service"]')->form());
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'L’état de l’unité a été modifié.');
        self::assertSame('Hors-service', $crawler->filter('table.units tbody tr')->eq(1)->filter('td')->eq(1)->text());

        $this->client->submit($crawler->filter('form[action$="/units/'.$m2->id.'/delete"]')->form());
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'L’unité a été retirée.');
        self::assertSame(['M1'], $crawler->filter('table.units tbody tr td:first-child')->each(static fn ($cell): string => $cell->text()));
    }

    public function testItChangesThePriceAtArrivalAndTheNotesOfAUnit(): void
    {
        $equipment = $this->equipment($this->category('Dériveurs', ProcessingMode::Pooled), 'Lasers', ['unitLabels' => ['207653'], 'priceAtArrival' => 750_000]);
        $unit = $equipment->units()[0];

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id));
        $this->client->click($crawler->filter('a[href$="/units/'.$unit->id.'/modifier"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Modifier l’unité 207653');

        $this->client->submitForm('Enregistrer', ['equipment_unit_edit[priceAtArrival]' => '-1']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Cette valeur doit être supérieure ou égale à zéro.');

        $this->client->submitForm('Enregistrer', ['equipment_unit_edit[priceAtArrival]' => '6900', 'equipment_unit_edit[notes]' => 'Voile neuve en 2025']);
        self::assertResponseRedirects($this->url('/materiel/'.$equipment->id));
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'L’unité a été modifiée.');
        self::assertSame("6\u{202f}900,00\u{a0}€", $crawler->filter('table.units tbody tr td')->eq(2)->text());
        self::assertSelectorTextSame('table.units .units__notes', 'Notes : Voile neuve en 2025');

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id.'/units/'.$unit->id.'/modifier'));
        self::assertSame('Voile neuve en 2025', $crawler->filter('#equipment_unit_edit_notes')->text());
        $this->client->submitForm('Enregistrer', ['equipment_unit_edit[priceAtArrival]' => '', 'equipment_unit_edit[notes]' => ' ']);
        $this->em->clear();
        $unit = $this->repository()->get($this->association->id, $equipment->id)->units()[0];
        self::assertSame([null, null], [$unit->priceAtArrival, $unit->notes]);
    }

    public function testAUnitStartsMissingOrOutOfServiceWithNotes(): void
    {
        $equipment = $this->equipment($this->category('Combinaisons', ProcessingMode::Pooled), 'Shorty Tribord');

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id));
        self::assertSame(['Prévu', 'En service', 'Manquante', 'Hors-service'], $crawler->filter('#equipment_unit_state label')->each(static fn ($label): string => $label->text()));
        $this->client->submitForm('Ajouter l’unité', ['equipment_unit[label]' => 'EFV8', 'equipment_unit[state]' => 'missing', 'equipment_unit[notes]' => 'Bleu, taille S', 'equipment_unit[statusComment]' => 'Perdue']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#equipment_unit_statusComment_error1', 'Seule une unité hors-service à sa création prend un commentaire d’état.');

        $this->client->submitForm('Ajouter l’unité', ['equipment_unit[label]' => 'EFV8', 'equipment_unit[state]' => 'missing', 'equipment_unit[notes]' => 'Bleu, taille S', 'equipment_unit[statusComment]' => '']);
        $this->client->followRedirect();
        $this->client->submitForm('Ajouter l’unité', ['equipment_unit[label]' => 'XS2', 'equipment_unit[state]' => 'out_of_service', 'equipment_unit[statusComment]' => 'Grignotée au torse']);
        $crawler = $this->client->followRedirect();

        self::assertSame(
            ['Manquante', 'Hors-service Commentaire d’état : Grignotée au torse'],
            $crawler->filter('table.units tbody tr')->each(static fn ($row): string => $row->filter('td')->eq(1)->text()),
        );
        self::assertSame(['Notes : Bleu, taille S'], $crawler->filter('table.units .units__notes')->each(static fn ($notes): string => $notes->text()));
    }

    public function testAUnitOfAnotherEquipmentCannotBeEdited(): void
    {
        $lasers = $this->equipment($this->category('Dériveurs', ProcessingMode::Pooled), 'Lasers', ['unitLabels' => ['1']]);
        $vests = $this->equipment($this->category('Gilets', ProcessingMode::Pooled), 'Gilets', ['unitLabels' => ['M1']]);

        $this->client->request('GET', $this->url('/materiel/'.$lasers->id.'/units/'.$vests->units()[0]->id.'/modifier'));

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * Issue #19: a row with more than two actions shows them in a menu, in two groups.
     */
    public function testAUnitRowGroupsItsActionsInAMenu(): void
    {
        $equipment = $this->equipment($this->category('Gilets', ProcessingMode::Pooled), 'Gilets', ['unitLabels' => ['M1', 'M2']]);
        [$m1, $m2] = $equipment->units();
        $equipment->changeUnitStateTo(new StateMachine(), $m2->id, EquipmentState::Decommissioned);
        $this->repository()->save($equipment);

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id));
        [$m1Row, $m2Row] = [$crawler->filter('table.units tbody tr')->eq(0), $crawler->filter('table.units tbody tr')->eq(1)];

        $trigger = $m1Row->filter('button[popovertarget]');
        self::assertCount(1, $trigger);
        self::assertSame('Actions', $trigger->text());
        self::assertSame('Actions : unité M1', $trigger->attr('aria-label'));
        $menu = $m1Row->filter('[popover]');
        self::assertSame($trigger->attr('popovertarget'), $menu->attr('id'));
        self::assertSame(['État', 'Unité'], $menu->filter('.menu__label')->each(static fn ($label): string => $label->text()));
        self::assertSame(
            ['Mettre hors-service', 'Envoyer en maintenance', 'Déclarer manquante', 'Décommissionner', 'Modifier l’unité', 'QR code', 'Retirer'],
            $menu->filter('.menu__item')->each(static fn ($item): string => $item->text()),
        );

        self::assertCount(0, $m2Row->filter('[popover]'), 'A row with two actions keeps its buttons.');
        self::assertSame(['Modifier l’unité', 'Retirer'], $m2Row->filter('.button')->each(static fn ($button): string => $button->text()));

        $this->client->submitForm('Mettre hors-service');
        $crawler = $this->client->followRedirect();
        self::assertSame('Hors-service', $crawler->filter('table.units tbody tr')->eq(0)->filter('td')->eq(1)->text());
    }

    public function testTheStateSectionUsesAMenuForMoreThanTwoTransitions(): void
    {
        $minibus = $this->equipment($this->category('Minibus', ProcessingMode::Individual), 'Minibus');
        $crawler = $this->client->request('GET', $this->url('/materiel/'.$minibus->id));
        $menu = $crawler->filter('#state-title ~ .actions [popover]');
        self::assertSame(
            ['Mettre hors-service', 'Envoyer en maintenance', 'Déclarer manquante', 'Décommissionner'],
            $menu->filter('.menu__item')->each(static fn ($item): string => $item->text()),
        );
        self::assertCount(0, $menu->filter('.menu__label'), 'The menu has one group, without a label.');

        $trailer = $this->equipment($this->category('Remorques', ProcessingMode::Individual), 'Remorque');
        $trailer->changeStateTo(new StateMachine(), EquipmentState::Missing);
        $this->repository()->save($trailer);
        $crawler = $this->client->request('GET', $this->url('/materiel/'.$trailer->id));
        self::assertCount(0, $crawler->filter('#state-title ~ .actions [popover]'));
        self::assertSame(['Retrouvée', 'Décommissionner'], $crawler->filter('#state-title ~ .actions .button')->each(static fn ($button): string => $button->text()));
    }

    public function testOnlyAPooledEquipmentHasUnits(): void
    {
        $equipment = $this->equipment($this->category('Plots', ProcessingMode::Quantity), 'Plots');

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id));
        self::assertCount(0, $crawler->filter('#equipment_unit_label'));

        $this->client->request('POST', $this->url('/materiel/'.$equipment->id.'/units'), ['equipment_unit' => ['label' => 'M1']]);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnEquipmentOfAnotherAssociationIsNotFound(): void
    {
        $other = EquipmentFactory::createOne([
            'category' => CategoryFactory::new(['association' => AssociationFactory::new(), 'processingMode' => ProcessingMode::Pooled]),
            'unitLabels' => ['M1'],
        ]);
        $unitId = $other->units()[0]->id;
        $path = $this->url('/materiel/'.$other->id);

        $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', $path.'/edit');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', $path.'/units/'.$unitId.'/modifier');
        self::assertResponseStatusCodeSame(404);

        // A page of the association gives the session that the stateless CSRF check needs.
        $this->client->request('GET', $this->url('/materiel'));
        foreach (['/delete', '/transitions/decommission', '/units/'.$unitId.'/delete', '/units/'.$unitId.'/transitions/decommission'] as $action) {
            $this->client->request('POST', $path.$action, ['_token' => 'csrf-token']);
            self::assertResponseStatusCodeSame(404, $action);
        }
        $this->client->request('POST', $path.'/units', ['equipment_unit' => ['label' => 'M2']]);
        self::assertResponseStatusCodeSame(404);

        self::assertCount(1, $this->repository()->listByAssociation($other->association->id));
    }

    public function testTheCategoryPageListsItsEquipment(): void
    {
        $category = $this->category('Plots', ProcessingMode::Quantity);
        $this->equipment($category, 'Plots orange', ['quantity' => 24]);
        $this->equipment($category, 'Cônes', ['quantity' => 12]);
        $this->equipment($this->category('Minibus', ProcessingMode::Individual), 'Minibus');

        $crawler = $this->client->request('GET', $this->url('/categories/'.$category->id));

        self::assertSame(['Nom', 'État', 'Quantité possédée', 'Emplacement'], $crawler->filter('#equipment-title + table th')->each(static fn ($cell): string => $cell->text()));
        self::assertSame(
            [['Cônes', 'En service', '12', 'Non renseigné'], ['Plots orange', 'En service', '24', 'Non renseigné']],
            $crawler->filter('#equipment-title + table tbody tr')->each(static fn ($row): array => $row->filter('td')->each(static fn ($cell): string => $cell->text())),
        );
        self::assertSelectorExists('a[href="'.$this->url('/materiel/new/'.$category->id).'"]');
        // The whole list is on the page: no link to the list of the category.
        self::assertSelectorNotExists('a[href="'.$this->url('/materiel/categorie/'.$category->id).'"]');
    }

    public function testTheCategoryPageShowsTenEquipmentAndLinksToTheFullList(): void
    {
        $category = $this->category('Plots', ProcessingMode::Quantity);
        foreach (range(1, 11) as $number) {
            $this->equipment($category, \sprintf('Plot %02d', $number));
        }

        $crawler = $this->client->request('GET', $this->url('/categories/'.$category->id));

        $names = $crawler->filter('#equipment-title + table tbody td:first-child')->each(static fn ($cell): string => $cell->text());
        self::assertCount(10, $names);
        self::assertSame(['Plot 01', 'Plot 10'], [$names[0], $names[9]]);
        $link = $crawler->filter('a[href="'.$this->url('/materiel/categorie/'.$category->id).'"]');
        self::assertSame('Voir tout le matériel (11)', $link->text());
    }

    public function testTheCategoryPageSaysWhenItHasNoEquipment(): void
    {
        $category = $this->category('Plots', ProcessingMode::Quantity);

        $this->client->request('GET', $this->url('/categories/'.$category->id));

        self::assertSelectorTextSame('#equipment-title + .empty', 'Aucun matériel dans cette catégorie pour le moment.');
    }

    public function testTheEquipmentListIsPaginated(): void
    {
        $category = $this->category('Plots', ProcessingMode::Quantity);
        foreach (range(1, 26) as $number) {
            $this->equipment($category, \sprintf('Plot %02d', $number));
        }

        $crawler = $this->client->request('GET', $this->url('/materiel/categorie/'.$category->id));
        self::assertCount(25, $crawler->filter('tbody tr'));
        self::assertSelectorTextSame('nav.pager [aria-current="page"]', '1');
        self::assertSelectorNotExists('nav.pager [rel="prev"]');
        $next = $crawler->filter('nav.pager a[rel="next"]');
        self::assertSame('Suivant', $next->text());

        $crawler = $this->client->click($next->link());
        self::assertSame(['Plot 26'], $crawler->filter('tbody td:first-child')->each(static fn ($cell): string => $cell->text()));
        self::assertSelectorTextSame('nav.pager a[rel="prev"]', 'Précédent');
        self::assertSelectorNotExists('nav.pager [rel="next"]');

        $this->client->request('GET', $this->url('/materiel?page=3'));
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', $this->url('/materiel?page=0'));
        self::assertResponseStatusCodeSame(404);
    }

    public function testAShortListHasNoPager(): void
    {
        $this->equipment($this->category('Plots', ProcessingMode::Quantity), 'Plots orange');

        $this->client->request('GET', $this->url('/materiel'));

        self::assertSelectorNotExists('nav.pager');
    }

    public function testAChangeOfStateIsLoggedWithTheUserAndAReadIsNot(): void
    {
        $equipment = $this->equipment($this->category('Minibus', ProcessingMode::Individual), 'Minibus', ['state' => EquipmentState::Planned]);
        $before = \count($this->entriesOfTheUser());

        $this->client->request('GET', $this->url('/materiel'));
        $this->client->request('GET', $this->url('/materiel/'.$equipment->id));
        self::assertCount($before, $this->entriesOfTheUser());

        $this->client->submitForm('Mettre en service');

        self::assertSame(
            [['action' => 'equipment.changed', 'target_id' => (string) $equipment->id, 'changes' => '{"state": ["planned", "in_service"]}']],
            \array_slice($this->entriesOfTheUser(), $before),
        );
    }

    private function category(string $name, ProcessingMode $processingMode): Category
    {
        return CategoryFactory::createOne(['association' => $this->association, 'name' => $name, 'processingMode' => $processingMode]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function equipment(Category $category, string $name, array $attributes = []): Equipment
    {
        return EquipmentFactory::createOne(['category' => $category, 'name' => $name] + $attributes);
    }

    private function onlyEquipment(): Equipment
    {
        $this->em->clear();
        $equipment = $this->repository()->listByAssociation($this->association->id);
        self::assertCount(1, $equipment);

        return $equipment[0];
    }

    /**
     * @return list<string>
     */
    private function transitionButtons(Crawler $crawler): array
    {
        return $crawler->filter('form[action*="/transitions/"] > button')->each(static fn ($button): string => $button->text());
    }

    private function repository(): EquipmentRepository
    {
        return self::getContainer()->get(EquipmentRepository::class);
    }

    private function url(string $path): string
    {
        return '/'.$this->association->slug->value.$path;
    }

    /**
     * @return list<array<string, mixed>> the action, target id and changes of the entries of the logged-in user
     */
    private function entriesOfTheUser(): array
    {
        return $this->em->getConnection()->fetchAllAssociative(
            'SELECT action, target_id, changes FROM audit_log WHERE actor_id = :actor ORDER BY id',
            ['actor' => (string) $this->user->id],
        );
    }
}
