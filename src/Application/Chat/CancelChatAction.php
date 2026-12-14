<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Domain\Exception\ChatException;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use App\Domain\ValueObject\Id\ConversationMessageId;

/**
 * The user cancels a write of the chatbot: the model reads at its next turn that the action did not run.
 */
final readonly class CancelChatAction
{
    public function __construct(private ConversationRepository $conversationRepository)
    {
    }

    /**
     * @throws ChatException
     */
    public function __invoke(User $user, ConversationId $conversationId, ConversationMessageId $actionId): void
    {
        $association = $user->association ?? throw ChatException::userWithoutAssociation($user->id);

        $conversation = $this->conversationRepository->get($association->id, $user->id, $conversationId);
        $conversation->cancelAction($actionId);
        $this->conversationRepository->save($conversation);
    }
}
