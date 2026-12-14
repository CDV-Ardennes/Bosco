<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Chat;

use App\Application\Chat\ChatUnavailable;
use App\Application\Chat\ConfirmChatAction as ConfirmChatActionUseCase;
use App\Domain\Exception\ChatException;
use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use App\Domain\ValueObject\Id\ConversationMessageId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * The user confirms a write of the chatbot: the worker runs it, then the chatbot reports its result (ADR 0024). The response is the conversation, as a fragment of the chat panel.
 */
#[Route(
    '/{slug}/assistant/conversations/{id}/actions/{actionId}/confirmer',
    name: 'chat_action_confirm',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'actionId' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class ConfirmChatAction
{
    public function __construct(
        private ChatGuard $chatGuard,
        private ConfirmChatActionUseCase $confirmChatAction,
        private ConversationRepository $conversationRepository,
        private ChatErrorResponder $chatErrorResponder,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id, string $actionId, #[CurrentUser] User $user): Response
    {
        $this->chatGuard->denyUnlessEnabled($association);

        $conversationId = new ConversationId($id);
        try {
            ($this->confirmChatAction)($user, $conversationId, new ConversationMessageId($actionId));
        } catch (ChatException|ChatUnavailable $e) {
            return $this->chatErrorResponder->respond($e);
        }

        return new Response($this->twig->render('chat/_conversation.html.twig', [
            'association' => $association,
            'conversation' => $this->conversationRepository->get($association->id, $user->id, $conversationId),
        ]));
    }
}
