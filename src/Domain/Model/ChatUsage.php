<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\ValueObject\Id\ChatUsageId;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Clock\Clock;

/**
 * The tokens that one turn of the chatbot used, counted against the quota of the association (ADR 0024). The record
 * stays when its user or its conversation is deleted, so that a deletion doesn't give tokens back.
 */
#[Entity]
#[Table(name: 'chat_usage')]
class ChatUsage
{
    #[Id]
    #[Column(type: 'chat_usage_id')]
    public private(set) ChatUsageId $id;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Association $association;

    #[ManyToOne(targetEntity: User::class)]
    #[JoinColumn(name: 'user_id', nullable: true, onDelete: 'SET NULL')]
    public private(set) ?User $user;

    #[ManyToOne(targetEntity: Conversation::class)]
    #[JoinColumn(name: 'conversation_id', nullable: true, onDelete: 'SET NULL')]
    public private(set) ?Conversation $conversation;

    #[Column(length: 100)]
    public private(set) string $model;

    #[Column]
    public private(set) int $inputTokens;

    #[Column]
    public private(set) int $outputTokens;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    private function __construct(Conversation $conversation, string $model, int $inputTokens, int $outputTokens)
    {
        $this->id = ChatUsageId::create();
        $this->association = $conversation->association;
        $this->user = $conversation->user;
        $this->conversation = $conversation;
        $this->model = $model;
        $this->inputTokens = max(0, $inputTokens);
        $this->outputTokens = max(0, $outputTokens);
        $this->createdAt = Clock::get()->now();
    }

    public static function record(Conversation $conversation, string $model, int $inputTokens, int $outputTokens): self
    {
        return new self($conversation, $model, $inputTokens, $outputTokens);
    }

    public function total(): int
    {
        return $this->inputTokens + $this->outputTokens;
    }
}
