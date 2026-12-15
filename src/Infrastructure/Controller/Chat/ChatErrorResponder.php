<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Chat;

use App\Application\Chat\ChatUnavailable;
use App\Application\Chat\ChatUnavailableReason;
use App\Domain\Exception\ChatException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Turns a refusal of the chatbot into a JSON response with a French text, that the panel shows.
 */
final readonly class ChatErrorResponder
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function respond(ChatException|ChatUnavailable $e): JsonResponse
    {
        if ($e instanceof ChatUnavailable) {
            if (ChatUnavailableReason::QuotaReached !== $e->reason) {
                throw new NotFoundHttpException('The chatbot is off for this association.', $e);
            }

            return $this->error('chat.error.quota_reached', JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        return match ($e->getCode()) {
            ChatException::NOT_FOUND => throw new NotFoundHttpException($e->getMessage(), $e),
            ChatException::TURN_IN_PROGRESS => $this->error('chat.error.turn_in_progress', JsonResponse::HTTP_CONFLICT),
            ChatException::FILE_FOR_ADMINS_ONLY => $this->error('chat.error.file_for_admins_only', JsonResponse::HTTP_FORBIDDEN),
            ChatException::FILE_TOO_LARGE => $this->error('chat.error.file_too_large', JsonResponse::HTTP_UNPROCESSABLE_ENTITY),
            ChatException::FILE_TOO_MANY_ROWS => $this->error('chat.error.file_too_many_rows', JsonResponse::HTTP_UNPROCESSABLE_ENTITY),
            ChatException::FILE_UNREADABLE => $this->error('chat.error.file_unreadable', JsonResponse::HTTP_UNPROCESSABLE_ENTITY),
            default => $this->error('chat.error.refused', JsonResponse::HTTP_UNPROCESSABLE_ENTITY),
        };
    }

    public function error(string $key, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $this->translator->trans($key)], $status);
    }
}
