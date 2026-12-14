<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Chat;

use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * The conversations of the user, as a fragment of the chat panel.
 */
#[Route('/{slug}/assistant/conversations', name: 'chat_conversation_index', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET'])]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ListConversations
{
    private const int LIMIT = 50;

    public function __construct(
        private ChatGuard $chatGuard,
        private ConversationRepository $conversationRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, #[CurrentUser] User $user): Response
    {
        $this->chatGuard->denyUnlessEnabled($association);

        return new Response($this->twig->render('chat/_conversations.html.twig', [
            'association' => $association,
            'conversations' => $this->conversationRepository->listByUser($association->id, $user->id, self::LIMIT),
        ]));
    }
}
