<?php
declare(strict_types=1);

namespace App\Infrastructure\Ai\Fake;

use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\UserMessage;
use Symfony\AI\Platform\Result\ResultInterface;
use Symfony\AI\Platform\Result\Stream\Delta\TextDelta;
use Symfony\AI\Platform\Result\StreamResult;
use Symfony\AI\Platform\Result\TextResult;
use Symfony\AI\Platform\TokenUsage\TokenUsage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;

/**
 * The model "fake" of the chatbot, in dev and test (ADR 0024): no call to a provider. It streams a French answer that
 * quotes the last message of the user, word by word. A test can queue the results of the next calls, such as tool
 * calls, with queue().
 */
#[When('dev')]
#[When('test')]
final class FakeModel
{
    public const string NAME = 'fake';
    public const int INPUT_TOKENS = 100;
    public const int OUTPUT_TOKENS = 20;

    /** @var list<ResultInterface|\Closure(MessageBag, array<string, mixed>): ResultInterface> */
    private array $queue = [];

    /** In dev, a pause between the words makes the stream visible. */
    private int $wordDelayMicroseconds;

    public function __construct(#[Autowire(param: 'kernel.environment')] string $environment = 'test')
    {
        $this->wordDelayMicroseconds = 'dev' === $environment ? 40_000 : 0;
    }

    /**
     * @param ResultInterface|\Closure(MessageBag, array<string, mixed>): ResultInterface ...$results the results of the next calls, in order
     */
    public function queue(ResultInterface|\Closure ...$results): void
    {
        array_push($this->queue, ...$results);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function answer(MessageBag $messages, array $options): ResultInterface
    {
        $next = array_shift($this->queue);
        $result = $next instanceof \Closure ? $next($messages, $options) : $next;
        $result ??= $this->echo($messages);

        if ($result instanceof TextResult && true === ($options['stream'] ?? false)) {
            $result = $this->stream($result->getContent());
        }
        $result->getMetadata()->add('token_usage', new TokenUsage(promptTokens: self::INPUT_TOKENS, completionTokens: self::OUTPUT_TOKENS));

        return $result;
    }

    private function echo(MessageBag $messages): TextResult
    {
        $user = $messages->getUserMessage();
        $text = $user instanceof UserMessage ? trim((string) $user->asText()) : '';

        return new TextResult(\sprintf('Bonjour, je suis l’assistant de test de Bosco. Vous avez écrit : « %s ».', '' !== $text ? $text : 'une photo'));
    }

    private function stream(string $text): StreamResult
    {
        $delay = $this->wordDelayMicroseconds;

        return new StreamResult((static function () use ($text, $delay): \Generator {
            foreach (preg_split('/(?<= )/u', $text) ?: [] as $word) {
                if ($delay > 0) {
                    usleep($delay);
                }
                yield new TextDelta($word);
            }
        })());
    }
}
