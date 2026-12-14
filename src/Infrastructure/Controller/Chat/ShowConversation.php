<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Chat;

use App\Domain\Exception\ChatException;
use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\ConversationId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * The messages of a conversation of the user, as a fragment of the chat panel.
 */
#[Route(
    '/{slug}/assistant/conversations/{id}',
    name: 'chat_conversation_show',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ShowConversation
{
    public function __construct(
        private ChatGuard $chatGuard,
        private ConversationRepository $conversationRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id, #[CurrentUser] User $user): Response
    {
        $this->chatGuard->denyUnlessEnabled($association);

        try {
            $conversation = $this->conversationRepository->get($association->id, $user->id, new ConversationId($id));
        } catch (ChatException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        return new Response($this->twig->render('chat/_conversation.html.twig', [
            'association' => $association,
            'conversation' => $conversation,
        ]));
    }
}
