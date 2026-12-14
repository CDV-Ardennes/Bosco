<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Application\Chat\Message\RunChatTurn;
use App\Domain\Exception\ChatException;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RunChatTurnHandler
{
    public function __construct(
        private ConversationRepository $conversationRepository,
        private ChatTurnRunner $chatTurnRunner,
    ) {
    }

    public function __invoke(RunChatTurn $message): void
    {
        try {
            $conversation = $this->conversationRepository->getById(new ConversationId($message->conversationId));
        } catch (ChatException) {
            return;
        }

        // A message delivered twice finds the turn ended.
        if (!$conversation->answering) {
            return;
        }

        $this->chatTurnRunner->run($conversation);
    }
}
