<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Ai;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\AI\Platform\Capability;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The chatbot sends photos and calls the MCP tools (ADR 0024): the default model and its fallback need both.
 */
final class ModelCatalogTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{non-empty-string}>
     */
    public static function models(): iterable
    {
        yield 'default, declared in ai.yaml' => ['mistral-5-0-flash'];
        yield 'fallback' => ['mistral-large-4'];
    }

    /**
     * @param non-empty-string $name
     */
    #[DataProvider('models')]
    public function testTheModelReadsImagesAndCallsTools(string $name): void
    {
        $model = self::getContainer()->get('ai.platform.model_catalog.mistral')->getModel($name);

        foreach ([Capability::INPUT_IMAGE, Capability::TOOL_CALLING, Capability::OUTPUT_STREAMING] as $capability) {
            self::assertTrue($model->supports($capability), \sprintf('%s lacks %s.', $name, $capability->value));
        }
    }
}
