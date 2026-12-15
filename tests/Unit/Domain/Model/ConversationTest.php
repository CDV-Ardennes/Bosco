<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\ChatException;
use App\Domain\Model\Association;
use App\Domain\Model\ChatActionStatus;
use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationMessage;
use App\Domain\Model\ConversationRole;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\ConversationMessageId;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Conversation::class)]
#[CoversClass(ConversationMessage::class)]
final class ConversationTest extends TestCase
{
    public function testAMemberStartsAConversationInTheirAssociation(): void
    {
        $user = self::member();

        $conversation = Conversation::start($user);

        self::assertSame($user, $conversation->user);
        self::assertSame($user->association, $conversation->association);
        self::assertTrue($conversation->isOwnedBy($user));
        self::assertFalse($conversation->isOwnedBy(self::member()));
        self::assertFalse($conversation->answering);
    }

    public function testASuperAdminHasNoChatbot(): void
    {
        $this->expectException(ChatException::class);

        Conversation::start(User::superAdmin(new Email('admin@example.com'), 'Super', 'Admin', 'hash'));
    }

    public function testAMessageStartsATurnAndNamesTheConversation(): void
    {
        $conversation = Conversation::start(self::member());

        $message = $conversation->ask('  Combien de gilets ?  ');

        self::assertSame([ConversationRole::User, 'Combien de gilets ?', null], [$message->role, $message->content, $message->photoPath]);
        self::assertSame('Combien de gilets ?', $conversation->title);
        self::assertTrue($conversation->answering);
        self::assertSame([$message], $conversation->messages());
    }

    public function testAPhotoGoesToADirectoryOfTheConversation(): void
    {
        $conversation = Conversation::start(self::member());

        $message = $conversation->ask('', 'jpg');

        self::assertSame($conversation->photoDirectory().'/'.$message->id.'.jpg', $message->photoPath);
        self::assertSame($conversation->association->id.'/chat/'.$conversation->id, $conversation->photoDirectory());
        self::assertSame('Photo', $conversation->title);
        self::assertSame($message->photoPath, $conversation->photoPath(strtoupper((string) $message->id)));
    }

    public function testAnAdminAttachesACsvFile(): void
    {
        $conversation = Conversation::start(self::member(Role::AssociationAdmin));

        $message = $conversation->ask('', fileName: 'Inventaire Combinaison CVVFCM.csv');

        self::assertSame($conversation->photoDirectory().'/'.$message->id.'.csv', $message->filePath);
        self::assertSame('Inventaire Combinaison CVVFCM.csv', $message->fileName);
        self::assertNull($message->photoPath);
        self::assertSame('Inventaire Combinaison CVVFCM.csv', $conversation->title);
    }

    public function testAMemberWhoIsNotAnAdminCannotAttachAFile(): void
    {
        $conversation = Conversation::start(self::member());

        $this->expectExceptionCode(ChatException::FILE_FOR_ADMINS_ONLY);

        $conversation->ask('Importe ce fichier', fileName: 'inventaire.csv');
    }

    public function testAMessageHasAPhotoOrAFileNotBoth(): void
    {
        $conversation = Conversation::start(self::member(Role::AssociationAdmin));

        $this->expectExceptionCode(ChatException::INVALID);

        $conversation->ask('', 'jpg', 'inventaire.csv');
    }

    public function testAnUnknownPhotoIsRefused(): void
    {
        $conversation = Conversation::start(self::member());
        $message = $conversation->ask('Bonjour');

        $this->expectExceptionCode(ChatException::NOT_FOUND);

        $conversation->photoPath((string) $message->id);
    }

    public function testAMessageNeedsATextOrAPhoto(): void
    {
        $this->expectExceptionCode(ChatException::INVALID);

        Conversation::start(self::member())->ask('   ');
    }

    public function testAMessageHasAMaximumLength(): void
    {
        $this->expectExceptionCode(ChatException::INVALID);

        Conversation::start(self::member())->ask(str_repeat('a', Conversation::MESSAGE_MAX_LENGTH + 1));
    }

    public function testAMessageWaitsForTheEndOfTheTurn(): void
    {
        $conversation = Conversation::start(self::member());
        $conversation->ask('Bonjour');

        try {
            $conversation->ask('Encore');
            self::fail('A message was accepted during a turn.');
        } catch (ChatException $e) {
            self::assertSame(ChatException::TURN_IN_PROGRESS, $e->getCode());
        }

        $conversation->addAnswer('Bonjour !', [], 100, 20);
        $conversation->endTurn();
        $conversation->ask('Encore');

        self::assertCount(3, $conversation->messages());
        self::assertSame([100, 20], [$conversation->messages()[1]->inputTokens, $conversation->messages()[1]->outputTokens]);
    }

    public function testAConfirmedActionRunsInANewTurnWithItsResult(): void
    {
        $conversation = Conversation::start(self::member());
        $conversation->ask('Signale la sangle de M4.');
        $conversation->addAnswer('', [['id' => 'call_1', 'name' => 'bosco_create_defect_report', 'arguments' => ['title' => 'Sangle']]]);
        $action = $conversation->addToolResult('call_1', 'bosco_create_defect_report', ['title' => 'Sangle'], 'ignored', pending: true);
        $conversation->endTurn();

        self::assertSame([$action], $conversation->pendingActions());
        self::assertSame(Conversation::PENDING_ACTION_RESULT, $action->content);

        $conversation->confirmAction($action->id);
        self::assertSame(ChatActionStatus::Confirmed, $action->actionStatus);
        self::assertTrue($conversation->answering);
        self::assertSame([], $conversation->pendingActions());

        $conversation->completeAction($action->id, '{"defectReportId": "x"}');
        // The result of the tool alone can say "pending", such as the status of a defect report: the model must know that the user confirmed.
        self::assertSame('L’utilisateur a confirmé l’action. Réponse de l’outil : {"defectReportId": "x"}', $action->content);
    }

    public function testACancelledActionTellsTheModelThatItDidNotRun(): void
    {
        $conversation = Conversation::start(self::member());
        $conversation->ask('Démarre un inventaire.');
        $action = $conversation->addToolResult('call_1', 'bosco_start_or_resume_inventory', [], '', pending: true);
        $conversation->endTurn();

        $conversation->cancelAction($action->id);

        self::assertSame([ChatActionStatus::Cancelled, Conversation::CANCELLED_ACTION_RESULT], [$action->actionStatus, $action->content]);
        self::assertFalse($conversation->answering);
        $this->expectExceptionCode(ChatException::INVALID);
        $conversation->confirmAction($action->id);
    }

    public function testANewMessageCancelsThePendingActions(): void
    {
        $conversation = Conversation::start(self::member());
        $conversation->ask('Démarre un inventaire.');
        $action = $conversation->addToolResult('call_1', 'bosco_start_or_resume_inventory', [], '', pending: true);
        $conversation->endTurn();

        $conversation->ask('Finalement, non.');

        self::assertSame(ChatActionStatus::Cancelled, $action->actionStatus);
    }

    public function testAToolCallThatRanIsNotAnAction(): void
    {
        $conversation = Conversation::start(self::member());
        $conversation->ask('M4 est présent.');
        $result = $conversation->addToolResult('call_1', 'bosco_record_inventory_sheet', [], '{"sheet": {}}');

        self::assertNull($result->actionStatus);
        self::assertSame('{"sheet": {}}', $result->content);
        $this->expectExceptionCode(ChatException::NOT_FOUND);
        $conversation->cancelAction(ConversationMessageId::create());
    }

    private static function member(Role $role = Role::User): User
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));

        return User::forAssociation(Association::register('Club de voile', $slugGenerator), new Email('jane@example.com'), 'Jane', 'Doe', 'hash', $role);
    }
}
