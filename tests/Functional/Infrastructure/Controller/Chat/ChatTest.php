<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Chat;

use App\Application\Chat\Message\RunChatTurn;
use App\Application\Chat\Message\RunConfirmedChatAction;
use App\Application\Chat\RunChatTurnHandler;
use App\Application\Chat\RunConfirmedChatActionHandler;
use App\Application\Inventory\StartInventory;
use App\Domain\Model\Association;
use App\Domain\Model\AttributeType;
use App\Domain\Model\ChatActionStatus;
use App\Domain\Model\ChatUsage;
use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationRole;
use App\Domain\Model\DefectReportStatus;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\StorageLocation;
use App\Domain\Model\User;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\ChatUsageRepository;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\Repository\StorageLocationRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Id\ConversationId;
use App\Infrastructure\Ai\Fake\FakeModel;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceOperationFactory;
use App\Infrastructure\DataFixtures\Factory\StorageLocationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Tests\Support\TestHub;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\ToolCallMessage;
use Symfony\AI\Platform\Message\UserMessage;
use Symfony\AI\Platform\Result\TextResult;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\AI\Platform\Result\ToolCallResult;
use Symfony\AI\Platform\Tool\Tool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * The chat panel and the turns of the chatbot (ADR 0024), with the fake model: no call to a provider. The turns call
 * the real MCP server through the kernel of the test (tests/Support/KernelPsr18Client.php).
 */
final class ChatTest extends WebTestCase
{
    private const string PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0\x1f\x15\xc4\x89\0\0\0\rIDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\0\0\0\0IEND\xaeB`\x82";
    private const string SLUG = '/club-de-voile';
    private const string FIXTURES = __DIR__.'/../../../../Fixtures/csv/';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;
    private User $member;
    private User $admin;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile', 'chatTokenQuota' => 1]);
        $this->member = UserFactory::createOne(['association' => $this->association, 'firstName' => 'Jane', 'lastName' => 'Doe']);
        $this->admin = UserFactory::new()->associationAdmin()->create(['association' => $this->association]);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testThePanelIsShownToAMemberOfAnAssociationWithTokens(): void
    {
        $this->client->loginUser($this->member);

        $this->client->request('GET', self::SLUG.'/tableau-de-bord');

        self::assertSelectorExists('.chat [data-controller="chat"], .chat[data-controller="chat"]');
        self::assertSelectorTextContains('.chat__notice', 'fournisseur du modèle');
    }

    public function testWithAQuotaOf0ThePanelIsHiddenAndTheRoutesRefuse(): void
    {
        $other = AssociationFactory::createOne(['name' => 'Ski club']);
        $this->client->loginUser(UserFactory::createOne(['association' => $other]));

        $this->client->request('GET', '/ski-club/tableau-de-bord');
        self::assertSelectorNotExists('.chat');

        $this->client->request('GET', '/ski-club/assistant/conversations');
        self::assertResponseStatusCodeSame(404);
        $this->send('/ski-club', 'Bonjour');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAMemberSendsAMessageAndReadsTheStreamedAnswer(): void
    {
        $this->client->loginUser($this->member);

        $conversationId = $this->send(self::SLUG, 'Combien de gilets ?');

        self::assertResponseStatusCodeSame(202);
        self::assertSame([RunChatTurn::class], array_map(static fn ($envelope): string => $envelope->getMessage()::class, $this->transport()->getSent()));

        $this->runTurn($conversationId);

        $updates = TestHub::in(self::getContainer())->updates();
        self::assertNotEmpty($updates);
        $topic = 'http://localhost/associations/'.$this->association->id.'/users/'.$this->member->id.'/chat';
        $text = '';
        $types = [];
        foreach ($updates as $update) {
            self::assertSame([$topic], $update->getTopics());
            self::assertTrue($update->isPrivate());
            $data = json_decode($update->getData(), true, flags: \JSON_THROW_ON_ERROR);
            \assert(\is_array($data) && \is_string($data['type']));
            $types[] = $data['type'];
            $text .= \is_string($data['text'] ?? null) ? $data['text'] : '';
        }
        self::assertSame('chat.done', end($types));
        self::assertSame('Bonjour, je suis l’assistant de test de Bosco. Vous avez écrit : « Combien de gilets ? ».', $text);

        $conversation = $this->conversation($conversationId);
        self::assertFalse($conversation->answering);
        self::assertSame('Combien de gilets ?', $conversation->title);
        $answer = $conversation->messages()[1];
        self::assertSame([ConversationRole::Assistant, $text, FakeModel::INPUT_TOKENS, FakeModel::OUTPUT_TOKENS], [$answer->role, $answer->content, $answer->inputTokens, $answer->outputTokens]);
        self::assertSame(FakeModel::INPUT_TOKENS + FakeModel::OUTPUT_TOKENS, self::getContainer()->get(ChatUsageRepository::class)->totalForAssociation($this->association->id));

        $this->client->request('GET', self::SLUG.'/assistant/conversations/'.$conversationId);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.chat-message--assistant', 'Vous avez écrit');
        $this->client->request('GET', self::SLUG.'/assistant/conversations');
        self::assertSelectorTextContains('.chat__conversation-title', 'Combien de gilets ?');
    }

    public function testAMessageWaitsForTheEndOfTheTurn(): void
    {
        $this->client->loginUser($this->member);
        $conversationId = $this->send(self::SLUG, 'Bonjour');

        $this->send(self::SLUG, 'Encore', $conversationId);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('L’assistant répond encore. Attendez la fin de sa réponse.', $this->error());
    }

    public function testTheQuotaStopsNewMessagesUntilASuperAdminRaisesIt(): void
    {
        $this->client->loginUser($this->member);
        $conversationId = $this->send(self::SLUG, 'Bonjour');
        $this->runTurn($conversationId);
        self::getContainer()->get(ChatUsageRepository::class)->save(ChatUsage::record($this->conversation($conversationId), 'fake', 999_000, 1_000));

        $this->send(self::SLUG, 'Encore', $conversationId);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('quota de l’assistant de l’association est épuisé', (string) $this->error());
        $this->client->request('GET', self::SLUG.'/tableau-de-bord');
        self::assertSelectorNotExists('.chat');

        $this->client->loginUser(UserFactory::new()->superAdmin()->create());
        $this->client->request('GET', '/admin/associations');
        $table = str_replace(["\u{202F}", "\u{A0}"], ' ', $this->client->getCrawler()->filter('table')->text());
        self::assertStringContainsString('1 million de jetons', $table);
        self::assertStringContainsString('1 000 120', $table);
        $this->client->request('GET', '/admin/associations/'.$this->association->id.'/quota');
        $this->client->submitForm('Enregistrer le quota', ['chat_quota[quota]' => '2']);
        self::assertResponseRedirects('/admin/associations/'.$this->association->id);

        $this->client->loginUser($this->member);
        $this->send(self::SLUG, 'Encore', $conversationId);
        self::assertResponseStatusCodeSame(202);
    }

    public function testAUserReadsAndDeletesTheirOwnConversationsOnly(): void
    {
        $this->client->loginUser($this->member);
        $conversationId = $this->send(self::SLUG, 'Bonjour');
        $this->runTurn($conversationId);

        $this->client->loginUser($this->admin);
        $this->client->request('GET', self::SLUG.'/assistant/conversations/'.$conversationId);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', self::SLUG.'/assistant/conversations/'.$conversationId.'/delete', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', self::SLUG.'/assistant/conversations');
        self::assertSelectorNotExists('.chat__conversation-title');
        $this->send(self::SLUG, 'Bonjour', $conversationId);
        self::assertResponseStatusCodeSame(404);

        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne(['chatTokenQuota' => 1])]));
        $this->client->request('GET', self::SLUG.'/assistant/conversations/'.$conversationId);
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->member);
        $this->client->request('POST', self::SLUG.'/assistant/conversations/'.$conversationId.'/delete', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', self::SLUG.'/assistant/conversations/'.$conversationId);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(FakeModel::INPUT_TOKENS + FakeModel::OUTPUT_TOKENS, self::getContainer()->get(ChatUsageRepository::class)->totalForAssociation($this->association->id), 'A deletion gives no token back.');
    }

    public function testTheModelGetsTheToolsOfTheUserOnly(): void
    {
        $seen = [];
        $capture = static function (MessageBag $messages, array $options) use (&$seen): TextResult {
            $tools = \is_array($options['tools'] ?? null) ? $options['tools'] : [];
            $seen[] = array_map(static fn (mixed $tool): string => $tool instanceof Tool ? $tool->getName() : '', $tools);

            return new TextResult('OK');
        };
        $this->fakeModel()->queue($capture, $capture);

        $this->client->loginUser($this->member);
        $this->runTurn($this->send(self::SLUG, 'Que peux-tu faire ?'));
        $this->client->loginUser($this->admin);
        $this->runTurn($this->send(self::SLUG, 'Que peux-tu faire ?'));

        sort($seen[0]);
        sort($seen[1]);
        self::assertSame(['bosco_create_defect_report', 'bosco_get_equipment', 'bosco_list_categories', 'bosco_list_equipment', 'bosco_list_locations', 'bosco_read_usage_guide'], $seen[0]);
        self::assertSame([
            'bosco_add_category_attributes', 'bosco_apply_equipment_transition', 'bosco_create_category', 'bosco_create_defect_report', 'bosco_get_equipment', 'bosco_import_equipment', 'bosco_list_categories', 'bosco_list_equipment', 'bosco_list_locations',
            'bosco_list_maintenance', 'bosco_plan_maintenance_operation', 'bosco_read_usage_guide', 'bosco_record_inventory_sheet', 'bosco_record_maintenance', 'bosco_set_equipment_attributes', 'bosco_start_or_resume_inventory', 'bosco_validate_inventory_sheet',
        ], $seen[1]);
    }

    public function testAnAdminRecordsASheetWithNoConfirmation(): void
    {
        $equipment = $this->pooled('M4', 'M5');
        $inventory = self::getContainer()->get(StartInventory::class)($this->association->id, $equipment->id, $this->admin);
        $this->fakeModel()->queue(
            new ToolCallResult([new ToolCall('call_1', 'bosco_record_inventory_sheet', ['inventoryId' => (string) $inventory->id, 'unitLabel' => 'M4', 'result' => 'present'])]),
            new TextResult('La fiche de M4 est enregistrée.'),
        );

        $this->client->loginUser($this->admin);
        $conversationId = $this->send(self::SLUG, 'M4 est présent.');
        $this->runTurn($conversationId);

        $this->em->clear();
        $sheets = self::getContainer()->get(InventoryRepository::class)->get($this->association->id, $inventory->id)->sheets();
        self::assertCount(1, $sheets);
        $conversation = $this->conversation($conversationId);
        self::assertSame([], $conversation->pendingActions());
        $roles = array_map(static fn ($message): ConversationRole => $message->role, $conversation->messages());
        self::assertSame([ConversationRole::User, ConversationRole::Assistant, ConversationRole::Tool, ConversationRole::Assistant], $roles);
        self::assertSame('La fiche de M4 est enregistrée.', $conversation->messages()[3]->content);
        self::assertSame(2 * (FakeModel::INPUT_TOKENS + FakeModel::OUTPUT_TOKENS), self::getContainer()->get(ChatUsageRepository::class)->totalForAssociation($this->association->id));
    }

    public function testTheModelReadsWhyACallIsRefusedAndTheLinkOfTheSession(): void
    {
        $equipment = $this->pooled('M4');
        $inventory = self::getContainer()->get(StartInventory::class)($this->association->id, $equipment->id, $this->admin);
        $item = ['inventoryId' => (string) $inventory->id, 'unitLabel' => 'M4'];
        $this->fakeModel()->queue(
            new ToolCallResult([new ToolCall('call_1', 'bosco_record_inventory_sheet', [...$item, 'state' => 'missing'])]),
            new ToolCallResult([new ToolCall('call_2', 'bosco_record_inventory_sheet', [...$item, 'status' => 'missing'])]),
            new ToolCallResult([new ToolCall('call_3', 'bosco_record_inventory_sheet', [...$item, 'result' => 'missing', 'validate' => true])]),
            new ToolCallResult([new ToolCall('call_4', 'bosco_record_inventory_sheet', [...$item, 'result' => 'present'])]),
            new TextResult('M4 est manquant.'),
        );

        $this->client->loginUser($this->admin);
        $conversationId = $this->send(self::SLUG, 'M4 est manquant.');
        $this->runTurn($conversationId);

        $this->em->clear();
        $results = array_values(array_map(
            static fn ($message): string => $message->content,
            array_filter($this->conversation($conversationId)->messages(), static fn ($message): bool => ConversationRole::Tool === $message->role),
        ));
        self::assertCount(4, $results);
        self::assertSame('A pooled equipment does not use "state". Use "result" instead.', $results[0]);
        self::assertStringStartsWith('Unknown argument "status".', $results[1]);
        self::assertSame('A validated sheet cannot change.', $results[3]);
        // The chatbot calls http://php/mcp, a host that the user can't open.
        $result = json_decode($results[2], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($result);
        self::assertIsArray($result['inventory']);
        self::assertSame(\sprintf('http://localhost%s/materiel/%s/inventaires/%s', self::SLUG, $equipment->id, $inventory->id), $result['inventory']['url']);
    }

    public function testAttributeValuesAreSetOnlyAfterTheConfirmation(): void
    {
        $category = CategoryFactory::createOne([
            'association' => $this->association,
            'name' => 'Bateaux moteur',
            'processingMode' => ProcessingMode::Individual,
            'attributes' => ['Filtre à huile' => AttributeType::Text, 'Puissance (CV)' => AttributeType::Number],
        ]);
        $equipment = EquipmentFactory::createOne(['category' => $category, 'name' => 'Newmatic 360 25 CV']);
        $this->fakeModel()->queue(
            new ToolCallResult([new ToolCall('call_1', 'bosco_set_equipment_attributes', ['equipmentId' => (string) $equipment->id, 'values' => [['name' => 'Filtre à huile', 'value' => '8M0162831'], ['name' => 'Puissance (CV)', 'value' => 25]]])]),
            new TextResult('Confirmez la modification des attributs.'),
            new TextResult('Les attributs sont enregistrés.'),
        );

        $this->client->loginUser($this->admin);
        $conversationId = $this->send(self::SLUG, 'Le filtre à huile du Newmatic 25 CV est le 8M0162831.');
        $this->runTurn($conversationId);

        $equipmentRepository = self::getContainer()->get(EquipmentRepository::class);
        $this->em->clear();
        self::assertTrue($equipmentRepository->get($this->association->id, $equipment->id)->attributeValues->isEmpty());
        $action = $this->conversation($conversationId)->pendingActions()[0] ?? null;
        self::assertNotNull($action);
        $this->client->request('GET', self::SLUG.'/assistant/conversations/'.$conversationId);
        self::assertSelectorTextContains('.chat-action__title', 'Modifier les attributs du matériel');
        self::assertSelectorTextContains('.chat-action__arguments', 'Newmatic 360 25 CV');
        self::assertSelectorTextContains('.chat-action__arguments', 'Filtre à huile');
        self::assertSelectorTextContains('.chat-action__arguments', '8M0162831');

        $this->client->request('POST', self::SLUG.'/assistant/conversations/'.$conversationId.'/actions/'.$action->id.'/confirmer', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseIsSuccessful();
        $sent = array_map(static fn ($envelope): object => $envelope->getMessage(), $this->transport()->getSent());
        $confirmed = end($sent);
        self::assertInstanceOf(RunConfirmedChatAction::class, $confirmed);
        self::getContainer()->get(RunConfirmedChatActionHandler::class)($confirmed);

        $this->em->clear();
        $loaded = $equipmentRepository->get($this->association->id, $equipment->id);
        self::assertSame(['8M0162831', 25], array_map(static fn ($attribute): mixed => $loaded->attributeValues->get((string) $attribute->id), $loaded->category->attributes));
    }

    public function testAStateChangeRunsOnlyAfterTheConfirmation(): void
    {
        $equipment = $this->pooled('M4');
        $this->fakeModel()->queue(
            new ToolCallResult([new ToolCall('call_1', 'bosco_apply_equipment_transition', ['equipmentId' => (string) $equipment->id, 'unitLabel' => 'M4', 'transition' => 'send_to_maintenance', 'statusComment' => 'Je resserre la vis de la barre.'])]),
            new TextResult('Confirmez le changement d’état.'),
            new TextResult('M4 est en maintenance.'),
        );

        $this->client->loginUser($this->admin);
        $conversationId = $this->send(self::SLUG, 'Mets M4 en maintenance.');
        $this->runTurn($conversationId);

        $equipmentRepository = self::getContainer()->get(EquipmentRepository::class);
        $this->em->clear();
        self::assertSame(EquipmentState::InService, $equipmentRepository->get($this->association->id, $equipment->id)->unitByLabel('M4')->state);
        $action = $this->conversation($conversationId)->pendingActions()[0] ?? null;
        self::assertNotNull($action);
        $this->client->request('GET', self::SLUG.'/assistant/conversations/'.$conversationId);
        self::assertSelectorTextContains('.chat-action__title', 'Changer l’état du matériel');
        self::assertSelectorTextContains('.chat-action__arguments', 'Envoyer en maintenance');
        self::assertSelectorTextContains('.chat-action__arguments', 'M4');
        self::assertSelectorTextContains('.chat-action__arguments', 'Commentaire d’état');
        self::assertSelectorTextContains('.chat-action__arguments', 'Je resserre la vis de la barre.');

        $this->client->request('POST', self::SLUG.'/assistant/conversations/'.$conversationId.'/actions/'.$action->id.'/confirmer', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseIsSuccessful();
        $sent = array_map(static fn ($envelope): object => $envelope->getMessage(), $this->transport()->getSent());
        $confirmed = end($sent);
        self::assertInstanceOf(RunConfirmedChatAction::class, $confirmed);
        self::getContainer()->get(RunConfirmedChatActionHandler::class)($confirmed);

        $this->em->clear();
        $unit = $equipmentRepository->get($this->association->id, $equipment->id)->unitByLabel('M4');
        self::assertSame([EquipmentState::InMaintenance, 'Je resserre la vis de la barre.'], [$unit->state, $unit->statusComment]);
    }

    public function testAMaintenanceIsRecordedOnlyAfterTheConfirmation(): void
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'name' => 'Bateaux moteur', 'processingMode' => ProcessingMode::Individual]);
        $boat = EquipmentFactory::createOne(['category' => $category, 'name' => 'Newmatic']);
        $planned = MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Vidange moteur', 'date' => new \DateTimeImmutable('+1 month'), 'note' => 'Kit entretien 100h']);
        $date = new \DateTimeImmutable('yesterday');
        $this->fakeModel()->queue(
            new ToolCallResult([new ToolCall('call_1', 'bosco_record_maintenance', [
                'equipmentId' => (string) $boat->id,
                'date' => $date->format('Y-m-d'),
                'plannedOperations' => [['id' => (string) $planned->id, 'cost' => 2800]],
                'extraOperations' => [['name' => 'Bougies', 'remark' => 'DCPR6E', 'cost' => 1600]],
            ])]),
            new TextResult('Confirmez la maintenance.'),
            new TextResult('La maintenance est enregistrée.'),
        );

        $this->client->loginUser($this->admin);
        $conversationId = $this->send(self::SLUG, 'J’ai fait la vidange et changé les bougies hier.');
        $this->runTurn($conversationId);

        $maintenanceRepository = self::getContainer()->get(MaintenanceRepository::class);
        self::assertSame([], $maintenanceRepository->listByEquipment($this->association->id, $boat->id));
        $action = $this->conversation($conversationId)->pendingActions()[0] ?? null;
        self::assertNotNull($action);
        $crawler = $this->client->request('GET', self::SLUG.'/assistant/conversations/'.$conversationId);
        self::assertSelectorTextContains('.chat-action__title', 'Enregistrer une maintenance');
        self::assertSame(
            ['Matériel' => 'Newmatic', 'Date' => $date->format('d/m/Y'), 'Intervenant' => 'Vous', 'Opération planifiée réalisée' => 'Vidange moteur · Kit entretien 100h · 28,00 €', 'Opération non planifiée' => 'Bougies · DCPR6E · 16,00 €'],
            array_combine(
                $crawler->filter('.chat-action__arguments dt')->each(static fn ($node): string => $node->text()),
                // The currency format separates the amount from the symbol with a no-break space.
                $crawler->filter('.chat-action__arguments dd')->each(static fn ($node): string => (string) preg_replace('/\s+/u', ' ', $node->text())),
            ),
        );

        $this->client->request('POST', self::SLUG.'/assistant/conversations/'.$conversationId.'/actions/'.$action->id.'/confirmer', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseIsSuccessful();
        $sent = array_map(static fn ($envelope): object => $envelope->getMessage(), $this->transport()->getSent());
        $confirmed = end($sent);
        self::assertInstanceOf(RunConfirmedChatAction::class, $confirmed);
        self::getContainer()->get(RunConfirmedChatActionHandler::class)($confirmed);

        $this->em->clear();
        $maintenances = $maintenanceRepository->listByEquipment($this->association->id, $boat->id);
        self::assertCount(1, $maintenances);
        self::assertSame(['Vidange moteur', 'Bougies'], array_map(static fn ($operation): string => $operation->name, $maintenances[0]->operations()));
        self::assertSame(4400, $maintenances[0]->totalCost());
        self::assertSame((string) $this->admin->id, (string) $maintenances[0]->performer?->id);
    }

    public function testADefectReportWithAPhotoRunsOnlyAfterTheConfirmation(): void
    {
        $equipment = $this->pooled('M4');
        $lastMessage = null;
        $this->fakeModel()->queue(
            static function (MessageBag $messages) use ($equipment): ToolCallResult {
                preg_match('/photoId : ([0-9a-f-]{36})/', (string) $messages->getUserMessage()?->asText(), $matches);

                return new ToolCallResult([new ToolCall('call_1', 'bosco_create_defect_report', [
                    'equipmentId' => (string) $equipment->id,
                    'unitLabel' => 'M4',
                    'title' => 'Sangle déchirée',
                    'description' => 'La sangle de l’épaule gauche est déchirée.',
                    'photoId' => $matches[1] ?? 'missing',
                ])]);
            },
            new TextResult('Confirmez le signalement.'),
            static function (MessageBag $messages) use (&$lastMessage): TextResult {
                $lastMessage = array_last($messages->getMessages());

                return new TextResult('Le signalement est créé.');
            },
        );

        $this->client->loginUser($this->member);
        $conversationId = $this->send(self::SLUG, 'La sangle de M4 est déchirée.', photo: true);
        $this->runTurn($conversationId);

        self::assertSame([], self::getContainer()->get(DefectReportRepository::class)->listByAssociation($this->association->id, DefectReportStatus::Pending));
        $action = $this->conversation($conversationId)->pendingActions()[0] ?? null;
        self::assertNotNull($action);
        $this->client->request('GET', self::SLUG.'/assistant/conversations/'.$conversationId);
        self::assertSelectorTextContains('.chat-action__title', 'Signaler un défaut');
        self::assertSelectorTextContains('.chat-action__arguments', 'Sangle déchirée');

        $this->client->request('POST', self::SLUG.'/assistant/conversations/'.$conversationId.'/actions/'.$action->id.'/confirmer', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseIsSuccessful();
        $sent = array_map(static fn ($envelope): object => $envelope->getMessage(), $this->transport()->getSent());
        $confirmed = end($sent);
        self::assertInstanceOf(RunConfirmedChatAction::class, $confirmed);
        self::getContainer()->get(RunConfirmedChatActionHandler::class)($confirmed);

        $this->em->clear();
        $reports = self::getContainer()->get(DefectReportRepository::class)->listByAssociation($this->association->id, DefectReportStatus::Pending);
        self::assertCount(1, $reports);
        self::assertSame(['Sangle déchirée', 'Jane'], [$reports[0]->title, $reports[0]->reporterFirstName]);
        \assert(null !== $reports[0]->photoPath);
        self::assertSame(self::PNG, stream_get_contents(self::getContainer()->get(PhotoStorage::class)->read($reports[0]->photoPath)));
        $conversation = $this->conversation($conversationId);
        self::assertFalse($conversation->answering);
        $action = $conversation->messages()[2];
        self::assertSame(ChatActionStatus::Confirmed, $action->actionStatus);
        self::assertStringContainsString('defectReportId', $action->content);
        $messages = $conversation->messages();
        self::assertSame('Le signalement est créé.', $messages[\count($messages) - 1]->content);
        // Mistral refuses a conversation that ends with a message of the assistant: the text that asked for the
        // confirmation is left out of the follow-up turn.
        self::assertInstanceOf(ToolCallMessage::class, $lastMessage);
        self::assertStringContainsString('defectReportId', (string) $lastMessage->asText());
    }

    public function testACancelledActionDoesNotRun(): void
    {
        $equipment = $this->pooled('M4');
        $this->fakeModel()->queue(
            new ToolCallResult([new ToolCall('call_1', 'bosco_start_or_resume_inventory', ['equipmentId' => (string) $equipment->id])]),
            new TextResult('Confirmez le démarrage.'),
        );

        $this->client->loginUser($this->admin);
        $conversationId = $this->send(self::SLUG, 'Démarre un inventaire des gilets.');
        $this->runTurn($conversationId);
        $action = $this->conversation($conversationId)->pendingActions()[0];

        $this->client->request('POST', self::SLUG.'/assistant/conversations/'.$conversationId.'/actions/'.$action->id.'/annuler', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.chat-action__status', 'Action annulée');
        self::assertSame(ChatActionStatus::Cancelled, $this->conversation($conversationId)->messages()[2]->actionStatus);
        $conversation = $this->conversation($conversationId);
        self::assertSame(Conversation::CANCELLED_ACTION_RESULT, $conversation->messages()[2]->content);
        self::assertFalse($conversation->answering, 'A cancellation runs no turn.');
        self::assertNull(self::getContainer()->get(InventoryRepository::class)->findInProgress($this->association->id, $equipment->id));
    }

    public function testAnAdminAttachesACsvFileThatTheModelReadsWithItsMessageOnly(): void
    {
        $seen = [];
        $capture = static function (MessageBag $messages) use (&$seen): TextResult {
            $seen[] = self::userTexts($messages);

            return new TextResult('Voici la correspondance des colonnes.');
        };
        $this->fakeModel()->queue($capture, $capture);
        $csv = (string) file_get_contents(self::FIXTURES.'inventaire-general-cvvfcm.csv');

        $this->client->loginUser($this->admin);
        $conversationId = $this->send(self::SLUG, 'Importe ce fichier.', csv: $csv, csvName: 'Inventaire Général CVVFCM - Feuille 1.csv');
        self::assertResponseStatusCodeSame(202);
        $this->runTurn($conversationId);
        $this->runTurn($this->send(self::SLUG, 'Les tables vont dans Mobilier.', $conversationId));

        $message = $this->conversation($conversationId)->messages()[0];
        self::assertSame('Inventaire Général CVVFCM - Feuille 1.csv', $message->fileName);
        \assert(null !== $message->filePath);
        $stored = (string) stream_get_contents(self::getContainer()->get(PhotoStorage::class)->read($message->filePath));
        self::assertSame(18, substr_count($stored, "\n"), 'The file keeps the rows that count only.');
        self::assertStringNotContainsString('FALSE', $stored);

        self::assertStringStartsWith("Importe ce fichier.\n\n[Fichier CSV joint : Inventaire Général CVVFCM - Feuille 1.csv]\n```csv\n", $seen[0][0]);
        self::assertStringContainsString('"Table Haute",MOBILIER,"CLUB DE VOILE",,"30,00 €"', $seen[0][0]);
        self::assertSame("Importe ce fichier.\n\n[Fichier CSV joint : Inventaire Général CVVFCM - Feuille 1.csv]", $seen[1][0], 'An older file is a mention only.');

        $this->client->request('GET', self::SLUG.'/assistant/conversations/'.$conversationId);
        self::assertSelectorTextContains('.chat-message--user .chat-message__attachment', 'Fichier joint : Inventaire Général CVVFCM - Feuille 1.csv');
    }

    public function testAWindows1252FileWithSemicolonsIsRead(): void
    {
        $seen = [];
        $this->fakeModel()->queue(static function (MessageBag $messages) use (&$seen): TextResult {
            $seen = self::userTexts($messages);

            return new TextResult('OK');
        });
        $csv = (string) mb_convert_encoding("IDENTIFICATION;COULEUR;TAILLE;ÉTAT\r\nXS2;noir/rouge;XS;À SURVEILLER\r\n;;;\r\n", 'Windows-1252', 'UTF-8');

        $this->client->loginUser($this->admin);
        $this->runTurn($this->send(self::SLUG, '', csv: $csv));

        self::assertStringContainsString("```csv\nIDENTIFICATION,COULEUR,TAILLE,ÉTAT\nXS2,noir/rouge,XS,\"À SURVEILLER\"\n```", $seen[0]);
    }

    public function testAMemberWhoIsNotAnAdminCannotAttachACsvFile(): void
    {
        $this->client->loginUser($this->member);

        $this->send(self::SLUG, 'Importe ce fichier.', csv: "Nom,Quantité\nPlots,24\n");

        self::assertResponseStatusCodeSame(403);
        self::assertSame('Seul un administrateur de l’association peut joindre un fichier CSV.', $this->error());
        self::assertSame([], self::getContainer()->get(ConversationRepository::class)->listByUser($this->association->id, $this->member->id, 10));
    }

    public function testACsvFileHasAtMost1MegabyteAnd500Rows(): void
    {
        $this->client->loginUser($this->admin);

        $this->send(self::SLUG, '', csv: str_repeat("Plots,24\n", 120_000));
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Un fichier CSV ne peut pas dépasser 1 Mo.', $this->error());

        $this->send(self::SLUG, '', csv: str_repeat("Plots,24\n", 501));
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Un fichier CSV ne peut pas dépasser 500 lignes remplies.', $this->error());

        $this->send(self::SLUG, '', csv: str_repeat("Plots,24\n", 500).str_repeat(",FALSE\n", 500));
        self::assertResponseStatusCodeSame(202);
    }

    public function testACategoryIsCreatedOnlyAfterTheConfirmation(): void
    {
        $this->fakeModel()->queue(
            new ToolCallResult([new ToolCall('call_1', 'bosco_create_category', ['name' => 'Combinaisons', 'processingMode' => 'pooled'])]),
            new TextResult('Confirmez la création de la catégorie.'),
            new TextResult('La catégorie est créée.'),
        );

        $this->client->loginUser($this->admin);
        $conversationId = $this->send(self::SLUG, 'Crée la catégorie Combinaisons.');
        $this->runTurn($conversationId);

        self::assertSame([], self::getContainer()->get(CategoryRepository::class)->listByAssociation($this->association->id));
        $this->client->request('GET', self::SLUG.'/assistant/conversations/'.$conversationId);
        self::assertSelectorTextContains('.chat-action__title', 'Créer une catégorie');
        self::assertSelectorTextContains('.chat-action__arguments', 'Combinaisons');
        self::assertSelectorTextContains('.chat-action__arguments', 'Unités identifiées');

        $this->confirm($conversationId);

        self::assertSame(['Combinaisons'], array_map(static fn ($category): string => $category->name, self::getContainer()->get(CategoryRepository::class)->listByAssociation($this->association->id)));
    }

    public function testTheCategoryCardsListTheNewAttributesAndTheirTypes(): void
    {
        $this->fakeModel()->queue(
            new ToolCallResult([new ToolCall('call_1', 'bosco_create_category', ['name' => 'Combinaisons', 'processingMode' => 'pooled', 'attributes' => [['name' => 'Couleur', 'type' => 'text']]])]),
            new TextResult('Confirmez la création de la catégorie.'),
            new TextResult('La catégorie est créée.'),
        );

        $this->client->loginUser($this->admin);
        $conversationId = $this->send(self::SLUG, 'Crée la catégorie Combinaisons, avec la couleur.');
        $this->runTurn($conversationId);
        $crawler = $this->client->request('GET', self::SLUG.'/assistant/conversations/'.$conversationId);
        self::assertEquals(['Nom' => 'Combinaisons', 'Mode de traitement' => 'Unités identifiées', 'Attribut « Couleur »' => 'Texte'], self::cardArguments($crawler));
        $this->confirm($conversationId);

        $categories = self::getContainer()->get(CategoryRepository::class)->listByAssociation($this->association->id);
        self::assertSame([['Couleur', AttributeType::Text]], array_map(static fn ($attribute): array => [$attribute->name, $attribute->type], $categories[0]->attributes));

        $this->fakeModel()->queue(
            new ToolCallResult([new ToolCall('call_2', 'bosco_add_category_attributes', ['categoryId' => (string) $categories[0]->id, 'attributes' => [['name' => 'Taille', 'type' => 'text'], ['name' => 'Longueur', 'type' => 'number']]])]),
            new TextResult('Confirmez l’ajout des attributs.'),
            new TextResult('Les attributs sont ajoutés.'),
        );
        $this->runTurn($this->send(self::SLUG, 'Ajoute la taille et la longueur.', $conversationId));
        $crawler = $this->client->request('GET', self::SLUG.'/assistant/conversations/'.$conversationId);
        self::assertSelectorTextContains('.chat-action--pending .chat-action__title', 'Ajouter des attributs à une catégorie');
        self::assertSame(['Catégorie' => 'Combinaisons', 'Attribut « Taille »' => 'Texte', 'Attribut « Longueur »' => 'Nombre'], self::cardArguments($crawler->filter('.chat-action--pending')));
        $this->em->clear();
        self::assertCount(1, self::getContainer()->get(CategoryRepository::class)->listByAssociation($this->association->id)[0]->attributes, 'Nothing is added before the confirmation.');

        $this->confirm($conversationId);

        $this->em->clear();
        self::assertSame(['Couleur', 'Taille', 'Longueur'], array_map(static fn ($attribute): string => $attribute->name, self::getContainer()->get(CategoryRepository::class)->listByAssociation($this->association->id)[0]->attributes));
    }

    public function testTheWetsuitFileImportsTheColourAndTheSizeAsAttributesOfTheUnits(): void
    {
        $wetsuits = CategoryFactory::createOne(['association' => $this->association, 'name' => 'Combinaisons', 'processingMode' => ProcessingMode::Pooled]);
        // The rows of the shorties Tribord noir/rouge, mapped as the user chose: the colour and the size go to
        // attributes, the year of the last check to a date attribute, the condition and the comment to the notes.
        $units = [];
        foreach (array_slice(file(self::FIXTURES.'inventaire-combinaison-cvvfcm.csv', \FILE_IGNORE_NEW_LINES) ?: [], 2) as $line) {
            [$label, $colour, $brand, $size, $type, , , , $checked, $inService, $condition, $comment] = str_getcsv($line, escape: '');
            if ('Tribord' === $brand && 'noir/rouge' === $colour && 'shorty' === $type) {
                $units[] = [
                    'label' => $label,
                    'state' => 'MANQUANT' === $inService ? 'missing' : 'in_service',
                    'notes' => implode(' : ', array_filter([$condition, $comment])) ?: null,
                    'attributes' => ['Couleur' => $colour, 'Taille' => $size, 'Vérifiée le' => $checked],
                ];
            }
        }
        self::assertCount(9, $units);
        $import = new ToolCallResult([new ToolCall('call_2', 'bosco_import_equipment', ['rows' => [['categoryId' => (string) $wetsuits->id, 'name' => 'Shorty Tribord noir/rouge', 'units' => $units]]])]);
        $this->fakeModel()->queue(
            new TextResult('Voici la correspondance des colonnes. COULEUR et TAILLE : des attributs ou les notes ?'),
            new ToolCallResult([new ToolCall('call_1', 'bosco_add_category_attributes', ['categoryId' => (string) $wetsuits->id, 'attributes' => [['name' => 'Couleur', 'type' => 'text'], ['name' => 'Taille', 'type' => 'text'], ['name' => 'Vérifiée le', 'type' => 'date']]])]),
            new TextResult('Confirmez l’ajout des attributs.'),
            new TextResult('Les attributs sont ajoutés.'),
            $import,
            new TextResult('Confirmez l’import.'),
            new TextResult('Le matériel est importé. 9 valeurs de « Vérifiée le » sont dans les notes.'),
        );

        $this->client->loginUser($this->admin);
        $conversationId = $this->send(self::SLUG, 'Importe ce fichier.', csv: (string) file_get_contents(self::FIXTURES.'inventaire-combinaison-cvvfcm.csv'));
        $this->runTurn($conversationId);
        $this->runTurn($this->send(self::SLUG, 'Couleur et taille en attributs, l’année de vérification en date.', $conversationId));
        $this->confirm($conversationId);
        $this->runTurn($this->send(self::SLUG, 'Importe les shorties Tribord noir/rouge.', $conversationId));

        $crawler = $this->client->request('GET', self::SLUG.'/assistant/conversations/'.$conversationId);
        self::assertSame(
            [
                'Matériel à créer' => '1',
                'Catégorie « Combinaisons »' => '1',
                'Unités identifiées' => '9',
                'État « En service »' => '8',
                'État « Manquante »' => '1',
                'Attribut « Couleur »' => '9 valeurs',
                'Attribut « Taille »' => '9 valeurs',
                'Attribut « Vérifiée le »' => '9 valeurs, dont 9 dans les notes',
            ],
            self::cardArguments($crawler->filter('.chat-action--pending')),
        );

        $this->confirm($conversationId);

        $this->em->clear();
        $shorties = self::getContainer()->get(EquipmentRepository::class)->listByAssociation($this->association->id)[0];
        $category = $shorties->category;
        $colour = (string) $category->attributeByName('Couleur')->id;
        $size = (string) $category->attributeByName('Taille')->id;
        self::assertSame('noir/rouge', $shorties->attributeValues->get($colour), 'The colour of every unit goes to the equipment.');
        $byLabel = [];
        foreach ($shorties->units() as $unit) {
            $byLabel[$unit->label] = [$unit->attributeValues->get($colour), $unit->attributeValues->get($size), $unit->notes];
        }
        self::assertSame([null, 'XS', "À SURVEILLER : grignotage torse\nVérifiée le : 2025"], $byLabel['XS2']);
        self::assertSame([null, 'M', "MANQUANT 2021,2022,2023,2024,2025\nVérifiée le : 2020"], $byLabel['M1']);
        self::assertSame([null, 'S', "BON\nVérifiée le : 2025"], $byLabel['S2']);
    }

    public function testAnImportShowsItsTotalsAndRunsOnlyAfterTheConfirmation(): void
    {
        $wetsuits = CategoryFactory::createOne(['association' => $this->association, 'name' => 'Combinaisons', 'processingMode' => ProcessingMode::Pooled]);
        $furniture = CategoryFactory::createOne(['association' => $this->association, 'name' => 'Mobilier', 'processingMode' => ProcessingMode::Quantity]);
        StorageLocationFactory::createOne(['association' => $this->association, 'name' => 'Hangar']);
        $rows = [
            ['categoryId' => (string) $wetsuits->id, 'name' => 'Shorty Tribord noir/rouge', 'location' => 'hangar', 'units' => [
                ['label' => 'XS1', 'notes' => 'BON', 'location' => 'Remorque'],
                ['label' => 'XS2', 'notes' => 'À SURVEILLER : grignotage torse'],
                ['label' => 'M1', 'state' => 'missing', 'notes' => 'MANQUANT 2021,2022,2023,2024,2025'],
            ]],
            ['categoryId' => (string) $furniture->id, 'name' => 'Table Haute', 'location' => 'Club-house', 'quantity' => 2, 'priceAtArrival' => 3_000, 'inventoryEntryDate' => '2021-06-04'],
            ['categoryId' => (string) $furniture->id, 'name' => 'Frigo de bar', 'location' => 'club-house', 'quantity' => 2, 'state' => 'out_of_service', 'statusComment' => 'Ne refroidit plus'],
        ];
        $toolCall = new ToolCallResult([new ToolCall('call_1', 'bosco_import_equipment', ['rows' => $rows])]);
        $this->fakeModel()->queue($toolCall, new TextResult('Confirmez l’import.'), $toolCall, new TextResult('Confirmez l’import.'), new TextResult('Le matériel est importé.'));

        $this->client->loginUser($this->admin);
        $cancelled = $this->send(self::SLUG, 'Importe le lot 1.');
        $this->runTurn($cancelled);
        $action = $this->conversation($cancelled)->pendingActions()[0];
        $this->client->request('POST', self::SLUG.'/assistant/conversations/'.$cancelled.'/actions/'.$action->id.'/annuler', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseIsSuccessful();
        self::assertSame([], self::getContainer()->get(EquipmentRepository::class)->listByAssociation($this->association->id), 'A cancel saves nothing.');

        $conversationId = $this->send(self::SLUG, 'Importe le lot 1.');
        $this->runTurn($conversationId);
        $crawler = $this->client->request('GET', self::SLUG.'/assistant/conversations/'.$conversationId);
        self::assertSelectorTextContains('.chat-action__title', 'Importer du matériel');
        self::assertSame(
            [
                'Matériel à créer' => '3',
                'Catégorie « Combinaisons »' => '1',
                'Catégorie « Mobilier »' => '2',
                'Unités identifiées' => '3',
                'Emplacements à créer' => 'Remorque, Club-house',
                'État « En service »' => '3',
                'État « Manquante »' => '1',
                'État « Hors-service »' => '1',
            ],
            array_combine(
                $crawler->filter('.chat-action__arguments dt')->each(static fn ($term): string => $term->text()),
                $crawler->filter('.chat-action__arguments dd')->each(static fn ($value): string => $value->text()),
            ),
        );

        $this->confirm($conversationId);

        $this->em->clear();
        $equipment = self::getContainer()->get(EquipmentRepository::class)->listByAssociation($this->association->id);
        self::assertSame(['Frigo de bar', 'Shorty Tribord noir/rouge', 'Table Haute'], array_map(static fn (Equipment $item): string => $item->name, $equipment));
        self::assertSame(
            [['M1', EquipmentState::Missing], ['XS1', EquipmentState::InService], ['XS2', EquipmentState::InService]],
            array_map(static fn ($unit): array => [$unit->label, $unit->state], $equipment[1]->units()),
        );
        self::assertSame([EquipmentState::OutOfService, 'Ne refroidit plus'], [$equipment[0]->state, $equipment[0]->statusComment]);
        self::assertSame(
            ['Club-house', 'Hangar', 'Remorque'],
            array_map(static fn (StorageLocation $location): string => $location->name, self::getContainer()->get(StorageLocationRepository::class)->listByAssociation($this->association->id)),
        );
    }

    /**
     * The arguments of the confirmation cards, by label.
     *
     * @return array<string, string>
     */
    private static function cardArguments(Crawler $card): array
    {
        return array_combine(
            $card->filter('.chat-action__arguments dt')->each(static fn (Crawler $term): string => $term->text()),
            $card->filter('.chat-action__arguments dd')->each(static fn (Crawler $value): string => $value->text()),
        );
    }

    /**
     * @param string|null $csv the contents of a CSV file to attach, named $csvName
     */
    private function send(string $slug, string $text, ?string $conversationId = null, bool $photo = false, ?string $csv = null, string $csvName = 'inventaire.csv'): string
    {
        $files = [];
        if ($photo) {
            $path = tempnam(sys_get_temp_dir(), 'chat').'.png';
            file_put_contents($path, self::PNG);
            $files = ['chat_message' => ['attachment' => new UploadedFile($path, 'photo.png', 'image/png', test: true)]];
        }
        if (null !== $csv) {
            $path = tempnam(sys_get_temp_dir(), 'chat').'.csv';
            file_put_contents($path, $csv);
            $files = ['chat_message' => ['attachment' => new UploadedFile($path, $csvName, 'text/csv', test: true)]];
        }

        $this->client->request('POST', $slug.'/assistant/messages', ['chat_message' => [
            'conversation' => $conversationId ?? '',
            'message' => $text,
            '_token' => 'csrf-token',
        ]], $files, ['HTTP_ORIGIN' => 'http://localhost']);

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) && \is_string($data['conversation'] ?? null) ? $data['conversation'] : '';
    }

    /**
     * The texts of the messages of the user that the model receives, in order.
     *
     * @return list<string>
     */
    private static function userTexts(MessageBag $messages): array
    {
        return array_values(array_map(
            static fn (UserMessage $message): string => (string) $message->asText(),
            array_filter($messages->getMessages(), static fn (object $message): bool => $message instanceof UserMessage),
        ));
    }

    private function error(): ?string
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) && \is_string($data['error'] ?? null) ? $data['error'] : null;
    }

    /**
     * Confirms the pending action of the conversation, and runs the worker.
     */
    private function confirm(string $conversationId): void
    {
        $action = $this->conversation($conversationId)->pendingActions()[0];
        $this->client->request('POST', self::SLUG.'/assistant/conversations/'.$conversationId.'/actions/'.$action->id.'/confirmer', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseIsSuccessful();
        $sent = array_map(static fn ($envelope): object => $envelope->getMessage(), $this->transport()->getSent());
        $confirmed = end($sent);
        self::assertInstanceOf(RunConfirmedChatAction::class, $confirmed);
        self::getContainer()->get(RunConfirmedChatActionHandler::class)($confirmed);
    }

    private function runTurn(string $conversationId): void
    {
        self::getContainer()->get(RunChatTurnHandler::class)(new RunChatTurn($conversationId));
    }

    private function conversation(string $id): Conversation
    {
        $this->em->clear();

        return self::getContainer()->get(ConversationRepository::class)->getById(new ConversationId($id));
    }

    private function fakeModel(): FakeModel
    {
        return self::getContainer()->get(FakeModel::class);
    }

    private function transport(): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);

        return $transport;
    }

    private function pooled(string ...$labels): Equipment
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'name' => 'Gilets', 'processingMode' => ProcessingMode::Pooled]);

        return EquipmentFactory::createOne(['category' => $category, 'name' => 'Gilets M', 'unitLabels' => $labels]);
    }
}
