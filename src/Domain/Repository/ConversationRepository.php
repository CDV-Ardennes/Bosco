<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\ChatException;
use App\Domain\Model\Conversation;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\ConversationId;
use App\Domain\ValueObject\Id\UserId;

interface ConversationRepository
{
    /**
     * A conversation of the user, in their association.
     *
     * @throws ChatException when the conversation does not exist or belongs to another user or association
     */
    public function get(AssociationId $associationId, UserId $userId, ConversationId $id): Conversation;

    /**
     * For the worker, which runs the turn of a conversation that the web process already checked.
     *
     * @throws ChatException when the conversation does not exist
     */
    public function getById(ConversationId $id): Conversation;

    /**
     * The conversations of the user in their association, the most recent first.
     *
     * @return list<Conversation>
     */
    public function listByUser(AssociationId $associationId, UserId $userId, int $limit): array;

    public function save(Conversation $conversation): void;

    public function delete(Conversation $conversation): void;
}
