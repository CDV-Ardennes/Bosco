<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Chat;

use App\Application\Chat\ChatUnavailable;
use App\Application\Chat\CsvFile;
use App\Application\Chat\SendChatMessage as SendChatMessageUseCase;
use App\Application\Photo\PhotoUpload;
use App\Domain\Exception\ChatException;
use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\ValueObject\Id\ConversationId;
use App\Infrastructure\Form\ChatMessageData;
use App\Infrastructure\Form\ChatMessageType;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Sends a message to the chatbot. The answer arrives on the chat topic of the user (ADR 0024): the response gives the
 * conversation only.
 */
#[Route('/{slug}/assistant/messages', name: 'chat_message_send', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['POST'])]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class SendChatMessage
{
    public function __construct(
        private ChatGuard $chatGuard,
        private SendChatMessageUseCase $sendChatMessage,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private ChatErrorResponder $chatErrorResponder,
    ) {
    }

    public function __invoke(Association $association, Request $request, #[CurrentUser] User $user): Response
    {
        $this->chatGuard->denyUnlessEnabled($association);

        $data = new ChatMessageData();
        $form = $this->formFactory->create(ChatMessageType::class, $data)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $errors = $form->getErrors(true);

            return new JsonResponse(
                ['error' => \count($errors) > 0 ? $errors->current()->getMessage() : null],
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $attachment = $data->attachment;
        $photo = null === $attachment || $data->isCsv() ? null : new PhotoUpload(
            fopen($attachment->getPathname(), 'r') ?: throw new \RuntimeException('The uploaded photo cannot be read.'),
            $attachment->guessExtension() ?? $attachment->getClientOriginalExtension(),
        );

        try {
            $file = null === $attachment || !$data->isCsv() ? null : CsvFile::read(
                $attachment->getContent(),
                $attachment->getClientOriginalName(),
            );
            $conversation = ($this->sendChatMessage)(
                $user,
                null !== $data->conversation && '' !== $data->conversation ? new ConversationId($data->conversation) : null,
                (string) $data->message,
                $photo,
                $file,
            );
        } catch (ChatException|ChatUnavailable $e) {
            return $this->chatErrorResponder->respond($e);
        }

        return new JsonResponse([
            'conversation' => (string) $conversation->id,
            'url' => $this->urls->generate('chat_conversation_show', ['slug' => $association->slug->value, 'id' => (string) $conversation->id]),
        ], Response::HTTP_ACCEPTED);
    }
}
