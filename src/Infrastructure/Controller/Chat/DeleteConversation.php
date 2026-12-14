<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Chat;

use App\Application\Chat\DeleteConversation as DeleteConversationUseCase;
use App\Domain\Exception\ChatException;
use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\ValueObject\Id\ConversationId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(
    '/{slug}/assistant/conversations/{id}/delete',
    name: 'chat_conversation_delete',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class DeleteConversation
{
    public function __construct(
        private ChatGuard $chatGuard,
        private DeleteConversationUseCase $deleteConversation,
        private ChatErrorResponder $chatErrorResponder,
    ) {
    }

    public function __invoke(Association $association, string $id, #[CurrentUser] User $user): Response
    {
        $this->chatGuard->denyUnlessEnabled($association);

        try {
            ($this->deleteConversation)($user, new ConversationId($id));
        } catch (ChatException $e) {
            return $this->chatErrorResponder->respond($e);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
