<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Notification;

use App\Application\Notification\NewDefectReportNotification;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\Inventory;
use App\Domain\Model\Notification;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Repository\NotificationRepository;
use App\Domain\ValueObject\Email;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\DefectReportFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\NotificationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Tests\Support\TestHub;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Mime\Email as MimeEmail;
use Symfony\Component\Mime\RawMessage;

/**
 * The notifications of an association, for its admins only (ADR 0020).
 */
final class NotificationTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;
    private User $admin;
    private User $member;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $this->admin = UserFactory::new()->associationAdmin()->create(['association' => $this->association, 'email' => new Email('jeanne@example.com')]);
        $this->member = UserFactory::createOne(['association' => $this->association, 'email' => new Email('paul@example.com')]);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testAnAdminSeesTheUnreadCountOnTheDashboardAndOpensTheList(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual, 'Minibus');
        self::mockTime('2026-12-14 09:00:00');
        $engine = $this->notify($equipment, 'Voyant moteur allumé');
        self::mockTime('2026-12-14 10:00:00');
        $this->notify($equipment, 'Pneu crevé')->markAsRead();
        $this->em->flush();
        NotificationFactory::createOne();
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');
        self::assertSelectorTextSame('.page-header .actions .count', '1');
        self::assertSame('1 notification non lue', $crawler->filter('.page-header .actions .count')->attr('aria-label'));
        self::assertSelectorExists('.sidebar a[href="/club-de-voile/notifications"]');

        $crawler = $this->client->click($crawler->filter('.page-header .actions a')->link());

        self::assertResponseIsSuccessful();
        self::assertPageTitleSame('Notifications | Club de voile');
        self::assertSelectorTextSame('h1 .count', '1');
        self::assertSame([
            ['Nouveau signalement « Pneu crevé » sur Minibus.', '14/12/2026 10:00', 'Lue'],
            ['Nouveau signalement « Voyant moteur allumé » sur Minibus.', '14/12/2026 09:00', 'Non lue Marquer comme lue'],
        ], $this->rows($crawler));
        self::assertSame('/club-de-voile/notifications/'.$engine->id, $crawler->filter('tr.notification--unread .notification__title')->attr('href'));
    }

    public function testAnAdminMarksOneNotificationThenAllAsRead(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual, 'Minibus');
        $first = $this->notify($equipment, 'Voyant moteur allumé');
        $this->notify($equipment, 'Pneu crevé');
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/club-de-voile/notifications');
        $this->client->submit($crawler->filter('form[action="/club-de-voile/notifications/'.$first->id.'/lue"]')->form());

        self::assertResponseRedirects('/club-de-voile/notifications');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'La notification a été marquée comme lue.');
        self::assertCount(1, $crawler->filter('tr.notification--unread'));
        self::assertSame(1, $this->unread());

        $this->client->submitForm('Tout marquer comme lu');

        self::assertResponseRedirects('/club-de-voile/notifications');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Toutes les notifications ont été marquées comme lues.');
        self::assertCount(0, $crawler->filter('tr.notification--unread'));
        self::assertCount(0, $crawler->selectButton('Tout marquer comme lu'));
        self::assertSame(0, $this->unread());
    }

    public function testAnAdminOpensAnUnreadNotificationFromTheList(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual, 'Minibus');
        $engine = $this->notify($equipment, 'Voyant moteur allumé');
        $this->notify($equipment, 'Pneu crevé');
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/club-de-voile/notifications');

        $this->client->click($crawler->filter('.notification__title[href="/club-de-voile/notifications/'.$engine->id.'"]')->link());

        self::assertResponseRedirects('/club-de-voile/signalements/'.$engine->actionParams['id'], 303);
        self::assertTrue($this->reloaded($engine)->isRead());
        self::assertSame(1, $this->unread());
        // The other admins see their counts go down (ADR 0022).
        self::assertSame(['notification.read'], $this->types($this->notificationUpdates()));
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.flash-success');
    }

    public function testOpeningANotificationThatIsAlreadyReadOnlyShowsItsPage(): void
    {
        self::mockTime('2026-12-14 09:00:00');
        $notification = $this->notify($this->equipment(ProcessingMode::Individual, 'Minibus'), 'Voyant moteur allumé');
        $notification->markAsRead();
        $this->em->flush();
        self::mockTime('2026-12-15 09:00:00');
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/club-de-voile/notifications/'.$notification->id);

        self::assertResponseRedirects('/club-de-voile/signalements/'.$notification->actionParams['id'], 303);
        self::assertEquals(new \DateTimeImmutable('2026-12-14 09:00:00'), $this->reloaded($notification)->readAt);
        self::assertSame([], $this->notificationUpdates());
    }

    public function testALoggedOutAdminOpensTheNotificationOfTheEmailAfterTheLogin(): void
    {
        $notification = $this->notify($this->equipment(ProcessingMode::Individual, 'Minibus'), 'Voyant moteur allumé');

        $this->client->request('GET', '/club-de-voile/notifications/'.$notification->id);
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        $this->client->submitForm('Se connecter', ['_username' => 'jeanne@example.com', '_password' => UserFactory::DEFAULT_PASSWORD]);

        self::assertResponseRedirects('/club-de-voile/notifications/'.$notification->id);
        $this->client->followRedirect();
        self::assertResponseRedirects('/club-de-voile/signalements/'.$notification->actionParams['id'], 303);
        self::assertSame(0, $this->unread());
    }

    public function testOpeningANotificationWhosePageIsGoneMarksItAsRead(): void
    {
        $report = DefectReportFactory::createOne(['equipment' => $this->equipment(ProcessingMode::Individual, 'Minibus')]);
        $notification = NotificationFactory::createOne(['payload' => NewDefectReportNotification::fromDefectReport($report)]);
        $this->em->remove($report);
        $this->em->flush();
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/club-de-voile/notifications/'.$notification->id);

        self::assertResponseRedirects('/club-de-voile/signalements/'.$report->id, 303);
        self::assertSame(0, $this->unread());
        $this->client->followRedirect();
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheSidebarShowsTheUnreadCountToTheAdminsOnEveryPage(): void
    {
        $this->notify($this->equipment(ProcessingMode::Individual, 'Minibus'), 'Voyant moteur allumé');
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/club-de-voile/materiel');

        self::assertSelectorTextSame('#live-sidebar-notifications .count', '1');
        // The badge is hidden from screen readers: the link reads its count as a sentence (ADR 0025).
        self::assertSame('true', $crawler->filter('#live-sidebar-notifications .count')->attr('aria-hidden'));
        self::assertSelectorTextSame('#live-sidebar-notifications .visually-hidden', '1 notification non lue');
        self::assertSelectorTextSame('#live-sidebar-notifications', 'Notifications 1 1 notification non lue');
    }

    public function testCreatingAndReadingANotificationIsAPrivateSignalToTheAdmins(): void
    {
        $equipment = $this->equipment(ProcessingMode::Quantity, 'Plots', ['quantity' => 24]);
        $inventory = Inventory::start($equipment, $this->member);
        self::getContainer()->get(InventoryRepository::class)->save($inventory);
        $this->client->loginUser($this->member);
        $this->client->request('GET', '/club-de-voile/materiel/'.$equipment->id.'/inventaires/'.$inventory->id.'/fiches/new');
        $this->client->submitForm('Enregistrer en brouillon', ['inventory_sheet[quantity]' => 22]);
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/club-de-voile/notifications');
        $this->client->submit($crawler->filter('tr.notification--unread form')->form());
        $this->notify($equipment, 'Pneu crevé');
        $this->client->request('GET', '/club-de-voile/notifications');
        $this->client->submitForm('Tout marquer comme lu');

        $updates = $this->notificationUpdates();
        self::assertSame(['notification.created', 'notification.read', 'notification.all_read'], $this->types($updates));
        self::assertSame([true, true, true], array_map(static fn (Update $update): bool => $update->isPrivate(), $updates));
    }

    public function testAMemberWhoIsNotAnAdminSeesNoNotification(): void
    {
        $this->notify($this->equipment(ProcessingMode::Individual, 'Minibus'), 'Voyant moteur allumé');
        $this->client->loginUser($this->member);

        $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.page-header .actions');
        self::assertSelectorNotExists('.sidebar a[href="/club-de-voile/notifications"]');
    }

    #[TestWith(['GET', '/club-de-voile/notifications'])]
    #[TestWith(['POST', '/club-de-voile/notifications/tout-lire'])]
    #[TestWith(['POST', '/club-de-voile/notifications/{id}/lue'])]
    #[TestWith(['GET', '/club-de-voile/notifications/{id}'])]
    public function testAMemberWhoIsNotAnAdminIsDenied(string $method, string $path): void
    {
        $notification = $this->notify($this->equipment(ProcessingMode::Individual, 'Minibus'), 'Voyant moteur allumé');
        $this->client->loginUser($this->member);

        $this->client->request($method, str_replace('{id}', (string) $notification->id, $path));

        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->unread());
    }

    public function testAnAdminOfAnotherAssociationIsDenied(): void
    {
        $other = AssociationFactory::createOne(['name' => 'Club de tennis']);
        $this->client->loginUser(UserFactory::new()->associationAdmin()->create(['association' => $other]));

        $this->client->request('GET', '/club-de-voile/notifications');

        self::assertResponseStatusCodeSame(403);
    }

    public function testANotificationOfAnotherAssociationIsNotFound(): void
    {
        $this->notify($this->equipment(ProcessingMode::Individual, 'Minibus'), 'Voyant moteur allumé');
        $other = NotificationFactory::createOne();
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/club-de-voile/notifications');

        $this->client->request('POST', '/club-de-voile/notifications/'.$other->id.'/lue', [
            '_token' => $crawler->filter('tr.notification--unread input[name=_token]')->attr('value'),
        ]);

        self::assertResponseStatusCodeSame(404);
        self::assertFalse($this->reloaded($other)->isRead());
    }

    public function testOpeningANotificationOfAnotherAssociationIsNotFound(): void
    {
        $other = NotificationFactory::createOne();
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/club-de-voile/notifications/'.$other->id);

        self::assertResponseStatusCodeSame(404);
        self::assertFalse($this->reloaded($other)->isRead());
    }

    public function testAPublicDefectReportNotifiesTheAdminsByEmail(): void
    {
        UserFactory::new()->associationAdmin()->create(['association' => $this->association, 'email' => new Email('lea@example.com')]);
        $equipment = $this->equipment(ProcessingMode::Individual, 'Minibus');

        $crawler = $this->client->request('GET', '/club-de-voile/signaler/'.$equipment->id);
        $this->client->submit($crawler->selectButton('Envoyer le signalement')->form([
            'defect_report[title]' => 'Voyant moteur allumé',
            'defect_report[description]' => 'Au retour de la régate.',
            'defect_report[firstName]' => 'Camille',
            'defect_report[lastName]' => 'Martin',
            'defect_report[email]' => 'camille@example.com',
        ]));

        self::assertResponseRedirects();
        self::assertEmailCount(2);
        $recipients = array_map(static function (RawMessage $email): string {
            \assert($email instanceof MimeEmail);

            return $email->getTo()[0]->getAddress();
        }, self::getMailerMessages());
        sort($recipients);
        self::assertSame(['jeanne@example.com', 'lea@example.com'], $recipients);
        self::assertEmailHeaderSame(self::getMailerMessage() ?? throw new \LogicException('No email.'), 'Subject', 'Club de voile : Nouveau signalement');
        self::assertSame(1, $this->unread());
    }

    public function testANewDraftSheetNotifiesTheAdminsWithoutAnEmail(): void
    {
        $equipment = $this->equipment(ProcessingMode::Quantity, 'Plots', ['quantity' => 24]);
        $inventory = Inventory::start($equipment, $this->member);
        self::getContainer()->get(InventoryRepository::class)->save($inventory);
        $this->client->loginUser($this->member);

        $this->client->request('GET', '/club-de-voile/materiel/'.$equipment->id.'/inventaires/'.$inventory->id.'/fiches/new');
        $this->client->submitForm('Enregistrer en brouillon', ['inventory_sheet[quantity]' => 22]);

        self::assertResponseRedirects();
        self::assertEmailCount(0);
        self::assertSame(1, $this->unread());

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/club-de-voile/notifications');
        self::assertStringContainsString('Nouvelle fiche d’inventaire en brouillon', $crawler->filter('tbody tr')->text());
        $this->client->click($crawler->filter('.notification__title')->link());
        self::assertResponseRedirects('/club-de-voile/materiel/'.$equipment->id.'/inventaires/'.$inventory->id, 303);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function equipment(ProcessingMode $processingMode, string $name, array $attributes = []): Equipment
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => $processingMode]);

        return EquipmentFactory::createOne($attributes + ['category' => $category, 'name' => $name]);
    }

    private function notify(Equipment $equipment, string $title): Notification
    {
        return NotificationFactory::createOne([
            'payload' => NewDefectReportNotification::fromDefectReport(DefectReportFactory::createOne(['equipment' => $equipment, 'title' => $title])),
        ]);
    }

    private function unread(): int
    {
        return self::getContainer()->get(NotificationRepository::class)->countUnread($this->association->id);
    }

    /**
     * @return list<Update> the updates published on the notification topic of the association
     */
    private function notificationUpdates(): array
    {
        $topic = 'http://localhost/associations/'.$this->association->id.'/notifications';

        return array_values(array_filter(
            TestHub::in(self::getContainer())->updates(),
            static fn (Update $update): bool => [$topic] === $update->getTopics(),
        ));
    }

    /**
     * @param list<Update> $updates
     *
     * @return list<mixed>
     */
    private function types(array $updates): array
    {
        return array_map(static fn (Update $update): mixed => ((array) json_decode($update->getData(), true, flags: \JSON_THROW_ON_ERROR))['type'] ?? null, $updates);
    }

    private function reloaded(Notification $notification): Notification
    {
        $this->em->clear();

        return self::getContainer()->get(NotificationRepository::class)->get($notification->association->id, $notification->id);
    }

    /**
     * @return list<list<string>>
     */
    private function rows(Crawler $crawler): array
    {
        return $crawler->filter('tbody tr')->each(
            static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => $cell->text()),
        );
    }
}
