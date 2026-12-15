<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Application\Chat\Message\RunChatTurn;
use App\Application\Photo\PhotoUpload;
use App\Domain\Exception\ChatException;
use App\Domain\Model\Conversation;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Id\ConversationId;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Saves a message of the user, with an optional photo or CSV file, in a new conversation or in one of theirs, and
 * starts a turn of the chatbot in the worker (ADR 0024).
 */
final readonly class SendChatMessage
{
    public function __construct(
        private ChatAvailability $chatAvailability,
        private ConversationRepository $conversationRepository,
        private PhotoStorage $photoStorage,
        private MessageBusInterface $bus,
    ) {
    }

    /**
     * @throws ChatUnavailable when the chatbot refuses new messages
     * @throws ChatException   when the conversation is not one of the user, or the message is refused
     */
    public function __invoke(User $user, ?ConversationId $conversationId, string $text, ?PhotoUpload $photo = null, ?CsvFile $file = null): Conversation
    {
        $association = $user->association ?? throw ChatException::userWithoutAssociation($user->id);
        $this->chatAvailability->assertAvailable($association);

        $conversation = null === $conversationId
            ? Conversation::start($user)
            : $this->conversationRepository->get($association->id, $user->id, $conversationId);

        $message = $conversation->ask($text, $photo?->extension, $file?->name);
        if (null !== $photo && null !== $message->photoPath) {
            $this->photoStorage->store($message->photoPath, $photo->contents);
        }
        if (null !== $file && null !== $message->filePath) {
            $this->storeText($message->filePath, $file->text);
        }

        $this->conversationRepository->save($conversation);
        $this->bus->dispatch(new RunChatTurn((string) $conversation->id));

        return $conversation;
    }

    private function storeText(string $path, string $text): void
    {
        $stream = fopen('php://temp', 'w+') ?: throw new \RuntimeException('Cannot open a temporary stream.');
        try {
            fwrite($stream, $text);
            rewind($stream);
            $this->photoStorage->store($path, $stream);
        } finally {
            fclose($stream);
        }
    }
}
