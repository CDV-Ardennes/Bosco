<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Chat;

use App\Application\Chat\ChatAgent;
use App\Application\Chat\ChatStream;
use App\Application\Chat\ChatTurnRunner;
use App\Application\Chat\ToolCallsStep;
use App\Application\Chat\ToolResultStep;
use App\Application\Chat\TurnOutcome;
use App\Domain\Model\Association;
use App\Domain\Model\ChatUsage;
use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationRole;
use App\Domain\Model\User;
use App\Domain\Repository\ChatUsageRepository;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\Service\TransactionRunner;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ChatTurnRunner::class)]
final class ChatTurnRunnerTest extends TestCase
{
    /** @var list<string> */
    private array $published = [];

    /** @var list<ChatUsage> */
    private array $usages = [];

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-14 10:00:00');
    }

    public function testTheChunksAreGroupedBySize(): void
    {
        $conversation = self::conversation();

        $this->runner(self::agent(['Bonjour, ', str_repeat('a', 45), 'fin.'], new TurnOutcome([], 'Réponse', 'fake', 100, 20)))->run($conversation);

        self::assertSame(['delta:Bonjour, '.str_repeat('a', 45), 'delta:fin.', 'done'], $this->published);
    }

    public function testTheChunksAreSentAfterAShortDelay(): void
    {
        $clock = $this->clock;
        $agent = self::agent([], new TurnOutcome([], 'ab', 'fake', 1, 1), static function () use ($clock): \Generator {
            yield 'a';
            $clock->sleep(0.2);
            yield 'b';
        });

        $this->runner($agent)->run(self::conversation());

        self::assertSame(['delta:ab', 'done'], $this->published, 'The pause between the chunks sends them at the next chunk.');
    }

    public function testTheTurnSavesTheToolCallsTheAnswerAndTheUsage(): void
    {
        $conversation = self::conversation();
        $outcome = new TurnOutcome([
            new ToolCallsStep('', [['id' => 'call_1', 'name' => 'bosco_create_defect_report', 'arguments' => ['title' => 'Sangle']]]),
            new ToolResultStep('call_1', 'bosco_create_defect_report', ['title' => 'Sangle'], Conversation::PENDING_ACTION_RESULT, true),
        ], 'Confirmez le signalement.', 'mistral-large-4', 1200, 80);

        $this->runner(self::agent(['Confirmez le signalement.'], $outcome))->run($conversation);

        self::assertFalse($conversation->answering);
        $messages = $conversation->messages();
        self::assertSame([ConversationRole::User, ConversationRole::Assistant, ConversationRole::Tool, ConversationRole::Assistant], array_map(static fn ($message) => $message->role, $messages));
        self::assertCount(1, $conversation->pendingActions());
        self::assertSame([1200, 80], [$messages[3]->inputTokens, $messages[3]->outputTokens]);
        self::assertCount(1, $this->usages);
        self::assertSame(['mistral-large-4', 1280, $conversation->association], [$this->usages[0]->model, $this->usages[0]->inputTokens + $this->usages[0]->outputTokens, $this->usages[0]->association]);
    }

    public function testAFailedTurnEndsWithAnErrorAndIsNotRetried(): void
    {
        $conversation = self::conversation();
        $agent = self::agent([], new TurnOutcome([], '', 'fake', 0, 0), static function (): \Generator {
            yield 'Bon';
            throw new \RuntimeException('The provider is down.');
        });

        $this->runner($agent)->run($conversation);

        self::assertFalse($conversation->answering);
        self::assertSame([], $this->usages);
        self::assertSame('error', end($this->published));
    }

    /**
     * @param list<string> $chunks
     */
    private static function agent(array $chunks, TurnOutcome $outcome, ?\Closure $stream = null): ChatAgent
    {
        return new class($chunks, $outcome, $stream) implements ChatAgent {
            /**
             * @param list<string> $chunks
             */
            public function __construct(private array $chunks, private TurnOutcome $outcome, private ?\Closure $stream)
            {
            }

            public function isConfigured(): bool
            {
                return true;
            }

            /**
             * @return \Generator<int, string, mixed, TurnOutcome>
             */
            public function run(Conversation $conversation): \Generator
            {
                /** @var iterable<int, string> $chunks */
                $chunks = null !== $this->stream ? ($this->stream)() : $this->chunks;
                foreach ($chunks as $chunk) {
                    yield $chunk;
                }

                return $this->outcome;
            }

            public function callTool(Conversation $conversation, string $toolName, array $arguments): string
            {
                return '';
            }
        };
    }

    private function runner(ChatAgent $agent): ChatTurnRunner
    {
        $stream = new class($this->published) implements ChatStream {
            /**
             * @param list<string> $published
             */
            public function __construct(private array &$published)
            {
            }

            public function delta(Conversation $conversation, string $text): void
            {
                $this->published[] = 'delta:'.$text;
            }

            public function done(Conversation $conversation): void
            {
                $this->published[] = 'done';
            }

            public function error(Conversation $conversation): void
            {
                $this->published[] = 'error';
            }
        };
        $chatUsageRepository = $this->createStub(ChatUsageRepository::class);
        $chatUsageRepository->method('save')->willReturnCallback(function (ChatUsage $usage): void {
            $this->usages[] = $usage;
        });
        $transactionRunner = $this->createStub(TransactionRunner::class);
        $transactionRunner->method('run')->willReturnCallback(static fn (callable $operation): mixed => $operation());

        return new ChatTurnRunner($agent, $stream, $this->createStub(ConversationRepository::class), $chatUsageRepository, $transactionRunner, $this->clock, new NullLogger());
    }

    private static function conversation(): Conversation
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));
        $user = User::forAssociation(Association::register('Club de voile', $slugGenerator), new Email('jane@example.com'), 'Jane', 'Doe', 'hash');
        $conversation = Conversation::start($user);
        $conversation->ask('Bonjour');

        return $conversation;
    }
}
