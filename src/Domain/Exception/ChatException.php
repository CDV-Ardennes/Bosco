<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\ConversationId;
use App\Domain\ValueObject\Id\ConversationMessageId;
use App\Domain\ValueObject\Id\UserId;

/**
 * The code tells the kind of refusal: NOT_FOUND, TURN_IN_PROGRESS or INVALID.
 */
final class ChatException extends \DomainException implements Exception
{
    public const int NOT_FOUND = 1;
    public const int TURN_IN_PROGRESS = 2;
    public const int INVALID = 3;

    public static function notFound(AssociationId $associationId, UserId $userId, ConversationId $id): self
    {
        return new self(\sprintf('Conversation "%s" not found for user "%s" in association "%s".', $id, $userId, $associationId), self::NOT_FOUND);
    }

    public static function notFoundById(ConversationId $id): self
    {
        return new self(\sprintf('Conversation "%s" not found.', $id), self::NOT_FOUND);
    }

    public static function userWithoutAssociation(UserId $userId): self
    {
        return new self(\sprintf('The user "%s" is not a member of an association, so they cannot use the chatbot.', $userId), self::INVALID);
    }

    public static function emptyMessage(): self
    {
        return new self('A message needs a text or a photo.', self::INVALID);
    }

    public static function messageTooLong(int $maxLength): self
    {
        return new self(\sprintf('A message cannot be longer than %d characters.', $maxLength), self::INVALID);
    }

    public static function turnInProgress(ConversationId $id): self
    {
        return new self(\sprintf('The chatbot is still answering in conversation "%s".', $id), self::TURN_IN_PROGRESS);
    }

    public static function actionNotFound(ConversationId $id, ConversationMessageId $actionId): self
    {
        return new self(\sprintf('Action "%s" not found in conversation "%s".', $actionId, $id), self::NOT_FOUND);
    }

    public static function actionNotPending(ConversationMessageId $actionId): self
    {
        return new self(\sprintf('The action "%s" does not wait for a confirmation.', $actionId), self::INVALID);
    }

    public static function actionNotConfirmed(ConversationMessageId $actionId): self
    {
        return new self(\sprintf('The action "%s" is not confirmed.', $actionId), self::INVALID);
    }

    public static function photoNotFound(ConversationId $id, string $photoId): self
    {
        return new self(\sprintf('Photo "%s" not found in conversation "%s".', $photoId, $id), self::NOT_FOUND);
    }
}
