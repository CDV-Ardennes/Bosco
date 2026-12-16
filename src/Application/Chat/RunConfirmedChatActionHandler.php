<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Application\Chat\Message\RunConfirmedChatAction;
use App\Domain\Exception\ChatException;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use App\Domain\ValueObject\Id\ConversationMessageId;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RunConfirmedChatActionHandler
{
    public function __construct(
        private ConversationRepository $conversationRepository,
        private ChatAgent $chatAgent,
        private ChatTurnRunner $chatTurnRunner,
    ) {
    }

    public function __invoke(RunConfirmedChatAction $message): void
    {
        try {
            $conversation = $this->conversationRepository->getById(new ConversationId($message->conversationId));
        } catch (ChatException) {
            return;
        }
        if (!$conversation->answering) {
            return;
        }

        $action = $conversation->confirmedActionToRun(new ConversationMessageId($message->actionId));
        if (null !== $action && null !== $action->toolName) {
            $result = $this->chatAgent->callTool($conversation, $action->toolName, $action->toolArguments ?? []);
            $conversation->completeAction($action->id, $result);
            $this->conversationRepository->save($conversation);
        }

        $this->chatTurnRunner->run($conversation);
    }
}
