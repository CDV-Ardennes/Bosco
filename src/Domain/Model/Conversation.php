<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\ChatException;
use App\Domain\ValueObject\Id\ConversationId;
use App\Domain\ValueObject\Id\ConversationMessageId;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping\OrderBy;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Clock\Clock;

/**
 * A conversation of a member with the chatbot (ADR 0024). It belongs to one user, in the association of this user,
 * and only this user reads it. A turn of the chatbot runs in the worker: while it runs, the user cannot send a message.
 *
 * Conversations are not in the audit log: their text stays out of it. The writes of the chatbot are audited by the
 * use cases that the MCP tools call.
 */
#[Entity]
#[Table(name: 'conversation')]
class Conversation
{
    use Timestamps;

    public const int MESSAGE_MAX_LENGTH = 4000;
    public const int TITLE_MAX_LENGTH = 100;
    private const int FILE_NAME_MAX_LENGTH = 255;

    /** The tool result that the model reads while a write waits for the user. */
    public const string PENDING_ACTION_RESULT = 'Action en attente de la confirmation de l’utilisateur. Elle n’a pas encore été exécutée.';
    public const string CANCELLED_ACTION_RESULT = 'L’utilisateur a annulé cette action. Elle n’a pas été exécutée.';
    private const string CONFIRMED_ACTION_RESULT = 'L’utilisateur a confirmé l’action. Réponse de l’outil : %s';

    #[Id]
    #[Column(type: 'conversation_id')]
    public private(set) ConversationId $id;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Association $association;

    #[ManyToOne(targetEntity: User::class)]
    #[JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) User $user;

    #[Column(length: self::TITLE_MAX_LENGTH)]
    public private(set) string $title = '';

    /** True from a message of the user, or a confirmed action, until the end of the turn of the chatbot. */
    #[Column]
    public private(set) bool $answering = false;

    /**
     * The id of a UUIDv7 grows in the process that creates it, so it orders the messages of a turn that share a second.
     *
     * @var Collection<int, ConversationMessage>
     */
    #[OneToMany(targetEntity: ConversationMessage::class, mappedBy: 'conversation', cascade: ['persist'], orphanRemoval: true)]
    #[OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $messages;

    private function __construct(Association $association, User $user)
    {
        $this->id = ConversationId::create();
        $this->association = $association;
        $this->user = $user;
        $this->messages = new ArrayCollection();
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    public static function start(User $user): self
    {
        if (null === $user->association) {
            throw ChatException::userWithoutAssociation($user->id);
        }

        return new self($user->association, $user);
    }

    /**
     * The directory of the photos and of the CSV files of the conversation in the PhotoStorage.
     */
    public function photoDirectory(): string
    {
        return \sprintf('%s/chat/%s', $this->association->id, $this->id);
    }

    /**
     * @return list<ConversationMessage>
     */
    public function messages(): array
    {
        return array_values($this->messages->toArray());
    }

    /**
     * Adds a message of the user and starts a turn. A write that still waits for a confirmation is cancelled: the user
     * moved on.
     *
     * @param string|null $photoExtension of the attached photo, such as "jpg": the photo goes to the path of the message
     * @param string|null $fileName       of the attached CSV file: only an admin of the association attaches one, to
     *                                    import equipment (ADR 0024)
     */
    public function ask(string $text, ?string $photoExtension = null, ?string $fileName = null): ConversationMessage
    {
        if ($this->answering) {
            throw ChatException::turnInProgress($this->id);
        }

        $text = trim($text);
        $fileName = null === $fileName ? null : mb_substr(trim($fileName), 0, self::FILE_NAME_MAX_LENGTH);
        if ('' === $text && null === $photoExtension && null === $fileName) {
            throw ChatException::emptyMessage();
        }
        if (null !== $photoExtension && null !== $fileName) {
            throw ChatException::photoAndFile();
        }
        if (null !== $fileName && Role::AssociationAdmin !== $this->user->role) {
            throw ChatException::fileForAdminsOnly($this->user->id);
        }
        if (mb_strlen($text) > self::MESSAGE_MAX_LENGTH) {
            throw ChatException::messageTooLong(self::MESSAGE_MAX_LENGTH);
        }

        foreach ($this->pendingActions() as $action) {
            $action->cancel(self::CANCELLED_ACTION_RESULT);
        }

        if ('' === $this->title) {
            $this->title = mb_substr('' !== $text ? $text : ($fileName ?? 'Photo'), 0, self::TITLE_MAX_LENGTH);
        }

        $message = ConversationMessage::fromUser($this, $text, $photoExtension, $fileName);
        $this->messages->add($message);
        $this->answering = true;
        $this->touch();

        return $message;
    }

    /**
     * An answer of the assistant during the turn: the text before its tool calls, or the final text with the tokens of
     * the turn.
     *
     * @param list<array{id: string, name: string, arguments: array<string, mixed>}> $toolCalls
     */
    public function addAnswer(string $content, array $toolCalls = [], ?int $inputTokens = null, ?int $outputTokens = null): ConversationMessage
    {
        $message = ConversationMessage::fromAssistant($this, $content, $toolCalls, $inputTokens, $outputTokens);
        $this->messages->add($message);
        $this->touch();

        return $message;
    }

    /**
     * @param array<string, mixed> $arguments
     * @param bool                 $pending   whether the call waits for the user: the content is then PENDING_ACTION_RESULT
     */
    public function addToolResult(string $toolCallId, string $toolName, array $arguments, string $content, bool $pending = false): ConversationMessage
    {
        $message = ConversationMessage::fromTool($this, $toolCallId, $toolName, $arguments, $pending ? self::PENDING_ACTION_RESULT : $content, $pending);
        $this->messages->add($message);
        $this->touch();

        return $message;
    }

    public function endTurn(): void
    {
        $this->answering = false;
        $this->touch();
    }

    /**
     * @return list<ConversationMessage>
     */
    public function pendingActions(): array
    {
        return array_values(array_filter($this->messages(), static fn (ConversationMessage $message): bool => $message->isPendingAction()));
    }

    /**
     * The user confirms a write: the worker runs it, then the chatbot reports the result in a new turn.
     */
    public function confirmAction(ConversationMessageId $actionId): ConversationMessage
    {
        if ($this->answering) {
            throw ChatException::turnInProgress($this->id);
        }

        $action = $this->pendingAction($actionId);
        $action->confirm();
        $this->answering = true;
        $this->touch();

        return $action;
    }

    /**
     * Gives a confirmed write the result of its tool call.
     */
    /**
     * The confirmed action of this id that is still to run, or null. A message that the worker receives twice finds the
     * result of the action already saved, so that the write doesn't run again.
     */
    public function confirmedActionToRun(ConversationMessageId $actionId): ?ConversationMessage
    {
        $action = $this->messages->findFirst(static fn (int $key, ConversationMessage $message): bool => $message->id->equals($actionId));

        return null !== $action
            && ChatActionStatus::Confirmed === $action->actionStatus
            && self::PENDING_ACTION_RESULT === $action->content
            && null !== $action->toolName ? $action : null;
    }

    public function completeAction(ConversationMessageId $actionId, string $result): void
    {
        $action = $this->message($actionId);
        if (ChatActionStatus::Confirmed !== $action->actionStatus) {
            throw ChatException::actionNotConfirmed($actionId);
        }

        $action->complete(\sprintf(self::CONFIRMED_ACTION_RESULT, $result));
        $this->touch();
    }

    public function cancelAction(ConversationMessageId $actionId): ConversationMessage
    {
        $action = $this->pendingAction($actionId);
        $action->cancel(self::CANCELLED_ACTION_RESULT);
        $this->touch();

        return $action;
    }

    /**
     * The path of a photo that the user attached to a message of this conversation.
     *
     * @param string $photoId the id of the message of the photo
     */
    public function photoPath(string $photoId): string
    {
        foreach ($this->messages as $message) {
            if (ConversationRole::User === $message->role && null !== $message->photoPath && (string) $message->id === strtolower(trim($photoId))) {
                return $message->photoPath;
            }
        }

        throw ChatException::photoNotFound($this->id, $photoId);
    }

    private function message(ConversationMessageId $id): ConversationMessage
    {
        return $this->messages->findFirst(static fn (int $key, ConversationMessage $message): bool => $message->id->equals($id))
            ?? throw ChatException::actionNotFound($this->id, $id);
    }

    private function pendingAction(ConversationMessageId $id): ConversationMessage
    {
        $action = $this->message($id);
        if (!$action->isPendingAction()) {
            throw ChatException::actionNotPending($id);
        }

        return $action;
    }
}
