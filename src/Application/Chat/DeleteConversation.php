<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Domain\Exception\ChatException;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Id\ConversationId;

/**
 * Deletes a conversation of the user with its messages and photos. The token usage stays: it counts against the quota.
 */
final readonly class DeleteConversation
{
    public function __construct(
        private ConversationRepository $conversationRepository,
        private PhotoStorage $photoStorage,
    ) {
    }

    /**
     * @throws ChatException when the conversation is not one of the user, or the chatbot is still answering in it
     */
    public function __invoke(User $user, ConversationId $conversationId): void
    {
        $association = $user->association ?? throw ChatException::userWithoutAssociation($user->id);

        $conversation = $this->conversationRepository->get($association->id, $user->id, $conversationId);
        // The worker would write the answer in a deleted conversation.
        if ($conversation->answering) {
            throw ChatException::turnInProgress($conversation->id);
        }

        $directory = $conversation->photoDirectory();
        $this->conversationRepository->delete($conversation);
        $this->photoStorage->deleteDirectory($directory);
    }
}
