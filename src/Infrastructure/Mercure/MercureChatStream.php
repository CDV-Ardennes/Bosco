<?php
declare(strict_types=1);

namespace App\Infrastructure\Mercure;

use App\Application\Chat\ChatStream;
use App\Domain\Model\Conversation;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Publishes a turn of the chatbot on the private chat topic of the user (ADR 0024). Unlike the signals of ADR 0022, a
 * chunk carries the text of the answer: only the user of the conversation may read the topic. The text is never
 * logged.
 */
#[AsAlias(ChatStream::class)]
final readonly class MercureChatStream implements ChatStream
{
    public const string TYPE_DELTA = 'chat.delta';
    public const string TYPE_DONE = 'chat.done';
    public const string TYPE_ERROR = 'chat.error';

    public function __construct(
        private HubInterface $hub,
        private Topics $topics,
        private LoggerInterface $logger,
    ) {
    }

    public function delta(Conversation $conversation, string $text): void
    {
        $this->publish($conversation, self::TYPE_DELTA, $text);
    }

    public function done(Conversation $conversation): void
    {
        $this->publish($conversation, self::TYPE_DONE);
    }

    public function error(Conversation $conversation): void
    {
        $this->publish($conversation, self::TYPE_ERROR);
    }

    private function publish(Conversation $conversation, string $type, ?string $text = null): void
    {
        $topic = $this->topics->chat($conversation->association->id, $conversation->user->id);
        $data = ['type' => $type, 'conversation' => (string) $conversation->id];
        if (null !== $text) {
            $data['text'] = $text;
        }

        try {
            $this->hub->publish(new Update($topic, json_encode($data, \JSON_THROW_ON_ERROR), private: true));
        } catch (\Throwable $e) {
            // Neither the exception object nor the data is logged: the trace holds the token, the data holds the text.
            $this->logger->error('The chat update "{type}" cannot be published: {error}', [
                'type' => $type,
                'conversation' => (string) $conversation->id,
                'error' => $e::class.': '.$e->getMessage(),
            ]);
        }
    }
}
