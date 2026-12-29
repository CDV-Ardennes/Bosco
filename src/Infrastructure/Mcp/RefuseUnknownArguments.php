<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use ApiPlatform\Mcp\JsonSchema\ToolInputSchemaFactory;
use ApiPlatform\Metadata\McpTool;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Refuses the arguments that a tool doesn't have, in the nested objects too (ADR 0021). API Platform drops them, so the
 * model would believe that a call with a wrong name was applied.
 *
 * The check is here and not in the JSON schema ("additionalProperties": false), because a call that the schema refuses is
 * a JSON-RPC error, which the model of the chatbot can't read.
 *
 * @implements ProviderInterface<object>
 */
#[AsDecorator('api_platform.mcp.state_provider')]
final readonly class RefuseUnknownArguments implements ProviderInterface
{
    /**
     * @param ProviderInterface<object> $inner
     */
    public function __construct(
        private ProviderInterface $inner,
        #[Autowire(service: 'api_platform.mcp.json_schema.tool_input_schema_factory')]
        private ToolInputSchemaFactory $inputSchemaFactory,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $arguments = $context['mcp_data'] ?? null;
        if ($operation instanceof McpTool && \is_array($arguments)) {
            self::check($arguments, ['properties' => [], ...$this->inputSchemaFactory->create($operation)]);
        }

        return $this->inner->provide($operation, $uriVariables, $context);
    }

    /**
     * @param array<mixed> $value  an object or a list of the arguments
     * @param array<mixed> $schema
     *
     * @throws InvalidToolInput when an object has a property that its schema doesn't have
     */
    private static function check(array $value, array $schema, string $path = ''): void
    {
        $items = $schema['items'] ?? null;
        $properties = $schema['properties'] ?? null;
        foreach ($value as $name => $child) {
            if (\is_array($items)) {
                $childSchema = $items;
            } elseif (\is_array($properties) && !isset($schema['additionalProperties'])) {
                $childSchema = $properties[$name] ?? throw new InvalidToolInput(\sprintf('Unknown argument "%s". %s', $path.$name, [] === $properties ? 'This tool takes no argument.' : \sprintf('Accepted: %s.', implode(', ', array_keys($properties)))));
            } else {
                // A map with free names, such as the attribute values of import_equipment.
                return;
            }

            if (\is_array($child) && \is_array($childSchema)) {
                self::check($child, $childSchema, $path.$name.'.');
            }
        }
    }
}
