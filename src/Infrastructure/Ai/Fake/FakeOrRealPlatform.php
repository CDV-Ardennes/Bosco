<?php
declare(strict_types=1);

namespace App\Infrastructure\Ai\Fake;

use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Model;
use Symfony\AI\Platform\ModelCatalog\FallbackModelCatalog;
use Symfony\AI\Platform\ModelCatalog\ModelCatalogInterface;
use Symfony\AI\Platform\Platform;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Result\DeferredResult;
use Symfony\AI\Platform\Test\MockPlatformFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;

/**
 * The platform of the chatbot in dev and test (config/packages/ai.yaml): the model "fake" answers with FakeModel, and
 * any other model calls Mistral, for a developer who set a real key in .env.local.
 */
#[When('dev')]
#[When('test')]
final class FakeOrRealPlatform implements PlatformInterface
{
    private ?Platform $fake = null;

    /** The messages of the current call: the closure of the mock platform receives them converted to arrays. */
    private ?MessageBag $messages = null;

    /** @var array<string, mixed> the options of the current call */
    private array $options = [];

    public function __construct(
        private readonly FakeModel $fakeModel,
        #[Autowire(service: 'ai.platform.mistral', lazy: true)]
        private readonly PlatformInterface $mistral,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function invoke(string|Model $model, array|string|object $input, array $options = []): DeferredResult
    {
        $name = $model instanceof Model ? $model->getName() : $model;
        if (FakeModel::NAME !== $name) {
            return $this->mistral->invoke($model, $input, $options);
        }
        if (!$input instanceof MessageBag) {
            throw new \InvalidArgumentException('The fake model reads a message bag.');
        }

        $this->messages = $input;
        $this->options = $options;
        $this->fake ??= MockPlatformFactory::createPlatform(fn (): mixed => $this->fakeModel->answer($this->messages ?? new MessageBag(), $this->options));

        return $this->fake->invoke($model, $input, $options);
    }

    public function getModelCatalog(): ModelCatalogInterface
    {
        return new FallbackModelCatalog();
    }
}
