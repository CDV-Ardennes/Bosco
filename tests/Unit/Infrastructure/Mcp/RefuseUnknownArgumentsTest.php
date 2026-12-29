<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Mcp;

use ApiPlatform\JsonSchema\Schema;
use ApiPlatform\JsonSchema\SchemaFactoryInterface;
use ApiPlatform\Mcp\JsonSchema\ToolInputSchemaFactory;
use ApiPlatform\Metadata\McpTool;
use ApiPlatform\State\ProviderInterface;
use App\Infrastructure\Mcp\InvalidToolInput;
use App\Infrastructure\Mcp\RefuseUnknownArguments;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(RefuseUnknownArguments::class)]
final class RefuseUnknownArgumentsTest extends TestCase
{
    private const array SCHEMA = [
        'type' => 'object',
        'properties' => [
            'name' => ['type' => 'string'],
            'rows' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                'label' => ['type' => 'string'],
                'attributes' => ['type' => ['object', 'null'], 'additionalProperties' => ['type' => 'string']],
            ]]],
        ],
    ];

    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $arguments
     */
    #[TestWith([self::SCHEMA, []])]
    #[TestWith([self::SCHEMA, ['name' => 'Gilets', 'rows' => [['label' => 'M4'], ['label' => 'M5']]]])]
    #[TestWith([self::SCHEMA, ['rows' => [['attributes' => ['Couleur' => 'Noir']]]]])]
    #[TestWith([['type' => 'object'], []])]
    public function testKnownArgumentsReachTheTool(array $schema, array $arguments): void
    {
        $input = new \stdClass();
        $inner = $this->createMock(ProviderInterface::class);
        $inner->expects($this->once())->method('provide')->willReturn($input);

        self::assertSame($input, $this->provider($inner, $schema)->provide(new McpTool(class: self::class), context: ['mcp_data' => $arguments]));
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $arguments
     */
    #[TestWith([self::SCHEMA, ['nom' => 'Gilets'], 'Unknown argument "nom". Accepted: name, rows.'])]
    #[TestWith([self::SCHEMA, ['rows' => [['label' => 'M4'], ['colour' => 'Noir']]], 'Unknown argument "rows.1.colour". Accepted: label, attributes.'])]
    #[TestWith([['type' => 'object'], ['page' => 2], 'Unknown argument "page". This tool takes no argument.'])]
    public function testAnUnknownArgumentIsRefused(array $schema, array $arguments, string $message): void
    {
        $inner = $this->createMock(ProviderInterface::class);
        $inner->expects($this->never())->method('provide');

        $this->expectException(InvalidToolInput::class);
        $this->expectExceptionMessage($message);

        $this->provider($inner, $schema)->provide(new McpTool(class: self::class), context: ['mcp_data' => $arguments]);
    }

    /**
     * @param ProviderInterface<object> $inner
     * @param array<string, mixed>      $schema
     */
    private function provider(ProviderInterface $inner, array $schema): RefuseUnknownArguments
    {
        $schemaFactory = self::createStub(SchemaFactoryInterface::class);
        $schemaFactory->method('buildSchema')->willReturnCallback(static function () use ($schema): Schema {
            $built = new Schema(Schema::VERSION_JSON_SCHEMA);
            foreach ($schema as $key => $value) {
                $built[$key] = $value;
            }

            return $built;
        });

        return new RefuseUnknownArguments($inner, new ToolInputSchemaFactory($schemaFactory));
    }
}
