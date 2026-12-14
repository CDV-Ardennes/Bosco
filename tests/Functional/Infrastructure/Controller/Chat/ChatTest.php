<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Chat;

use App\Application\Chat\Message\RunChatTurn;
use App\Application\Chat\Message\RunConfirmedChatAction;
use App\Application\Chat\RunChatTurnHandler;
use App\Application\Chat\RunConfirmedChatActionHandler;
use App\Application\Inventory\StartInventory;
use App\Domain\Model\Association;
use App\Domain\Model\ChatActionStatus;
use App\Domain\Model\ChatUsage;
use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationRole;
use App\Domain\Model\DefectReportStatus;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\ChatUsageRepository;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Id\ConversationId;
use App\Infrastructure\Ai\Fake\FakeModel;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Tests\Support\TestHub;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\ToolCallMessage;
use Symfony\AI\Platform\Result\TextResult;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\AI\Platform\Result\ToolCallResult;
use Symfony\AI\Platform\Tool\Tool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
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
        self::assertResponseRedirects('/admin/associations');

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
        self::assertSame(['bosco_create_defect_report', 'bosco_get_equipment', 'bosco_list_categories', 'bosco_list_equipment'], $seen[0]);
        self::assertSame([
            'bosco_apply_equipment_transition', 'bosco_create_defect_report', 'bosco_get_equipment', 'bosco_import_equipment', 'bosco_list_categories', 'bosco_list_equipment',
            'bosco_record_inventory_sheet', 'bosco_start_or_resume_inventory', 'bosco_validate_inventory_sheet',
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

    private function send(string $slug, string $text, ?string $conversationId = null, bool $photo = false): string
    {
        $files = [];
        if ($photo) {
            $path = tempnam(sys_get_temp_dir(), 'chat').'.png';
            file_put_contents($path, self::PNG);
            $files = ['chat_message' => ['photo' => new UploadedFile($path, 'photo.png', 'image/png', test: true)]];
        }

        $this->client->request('POST', $slug.'/assistant/messages', ['chat_message' => [
            'conversation' => $conversationId ?? '',
            'message' => $text,
            '_token' => 'csrf-token',
        ]], $files, ['HTTP_ORIGIN' => 'http://localhost']);

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) && \is_string($data['conversation'] ?? null) ? $data['conversation'] : '';
    }

    private function error(): ?string
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) && \is_string($data['error'] ?? null) ? $data['error'] : null;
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
