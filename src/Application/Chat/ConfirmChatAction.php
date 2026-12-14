<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Application\Chat\Message\RunConfirmedChatAction;
use App\Domain\Exception\ChatException;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use App\Domain\ValueObject\Id\ConversationMessageId;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The user confirms a write of the chatbot. The worker runs it with the arguments that the user saw, then the chatbot
 * reports the result (ADR 0024).
 */
final readonly class ConfirmChatAction
{
    public function __construct(
        private ChatAvailability $chatAvailability,
        private ConversationRepository $conversationRepository,
        private MessageBusInterface $bus,
    ) {
    }

    /**
     * @throws ChatUnavailable
     * @throws ChatException
     */
    public function __invoke(User $user, ConversationId $conversationId, ConversationMessageId $actionId): void
    {
        $association = $user->association ?? throw ChatException::userWithoutAssociation($user->id);
        $this->chatAvailability->assertAvailable($association);

        $conversation = $this->conversationRepository->get($association->id, $user->id, $conversationId);
        $conversation->confirmAction($actionId);
        $this->conversationRepository->save($conversation);

        $this->bus->dispatch(new RunConfirmedChatAction((string) $conversation->id, (string) $actionId));
    }
}
