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
            default => $this->error('chat.error.refused', JsonResponse::HTTP_UNPROCESSABLE_ENTITY),
        };
    }

    public function error(string $key, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $this->translator->trans($key)], $status);
    }
}
