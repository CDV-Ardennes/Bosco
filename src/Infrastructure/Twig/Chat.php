<?php
declare(strict_types=1);

namespace App\Infrastructure\Twig;

use App\Application\Chat\ChatAvailability;
use App\Domain\Model\Association;
use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationMessage;
use App\Domain\Model\ConversationRole;
use App\Infrastructure\Form\ChatMessageType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Twig\Attribute\AsTwigFunction;

/**
 * The chat panel of the layout (ADR 0024).
 */
final readonly class Chat
{
    public function __construct(
        private ChatAvailability $chatAvailability,
        private FormFactoryInterface $formFactory,
    ) {
    }

    #[AsTwigFunction('chat_form')]
    public function form(): FormView
    {
        return $this->formFactory->create(ChatMessageType::class)->createView();
    }

    /**
     * The layout shows the panel when the instance has a key and the association has tokens left.
     */
    #[AsTwigFunction('chat_enabled')]
    public function enabled(Association $association): bool
    {
        return $this->chatAvailability->isAvailable($association);
    }

    /**
     * The messages that the panel shows: the messages of the user, the answers with a text, and the actions. The
     * results of the reads are for the model only.
     *
     * @return list<ConversationMessage>
     */
    #[AsTwigFunction('chat_visible_messages')]
    public function visibleMessages(Conversation $conversation): array
    {
        return array_values(array_filter(
            $conversation->messages(),
            static fn (ConversationMessage $message): bool => match ($message->role) {
                ConversationRole::User => true,
                ConversationRole::Assistant => '' !== trim($message->content),
                ConversationRole::Tool => null !== $message->actionStatus,
            },
        ));
    }
}
