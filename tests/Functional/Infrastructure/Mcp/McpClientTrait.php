<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Mcp;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Response;

/**
 * Calls the MCP server like a client does: the JSON-RPC handshake once per token, then the requests in the session.
 */
trait McpClientTrait
{
    private KernelBrowser $client;

    /** @var array<string, string> the MCP session of each token */
    private array $mcpSessions = [];

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<mixed> the structured content of the result
     */
    private function callTool(string $secret, string $name, array $arguments = []): array
    {
        $response = $this->mcp($secret, 'tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
        self::assertArrayHasKey('result', $response, json_encode($response, \JSON_THROW_ON_ERROR));
        self::assertFalse(self::at($response, 'result.isError'));
        $content = self::at($response, 'result.structuredContent');
        self::assertIsArray($content);

        return $content;
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return string the reason of a refused call, which the result gives with isError
     */
    private function callToolError(string $secret, string $name, array $arguments = []): string
    {
        $response = $this->mcp($secret, 'tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
        self::assertArrayHasKey('result', $response, json_encode($response, \JSON_THROW_ON_ERROR));
        self::assertTrue(self::at($response, 'result.isError'), 'The tool call did not fail.');

        return self::text($response, 'result.content.0.text');
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return string the message of the JSON-RPC error of a call that the JSON schema of the tool refuses
     */
    private function callToolSchemaError(string $secret, string $name, array $arguments = []): string
    {
        $response = $this->mcp($secret, 'tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
        self::assertArrayHasKey('error', $response, 'The JSON schema did not refuse the call.');

        return self::text($response, 'error.message');
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<mixed> the JSON-RPC response
     */
    private function mcp(string $secret, string $method, array $params = []): array
    {
        $this->mcpSessions[$secret] ??= $this->initialize($secret);
        $response = $this->post($secret, ['jsonrpc' => '2.0', 'id' => 2, 'method' => $method, 'params' => (object) $params], $this->mcpSessions[$secret]);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $decoded = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    /**
     * The value at a dotted path of decoded JSON, such as "inventory.remainingUnits.0.label".
     *
     * @param array<mixed> $data
     */
    private static function at(array $data, string $path): mixed
    {
        $value = $data;
        foreach (explode('.', $path) as $key) {
            self::assertIsArray($value, \sprintf('No array before "%s" in "%s".', $key, $path));
            self::assertArrayHasKey($key, $value, \sprintf('No "%s" in "%s".', $key, $path));
            $value = $value[$key];
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    private static function text(array $data, string $path): string
    {
        $value = self::at($data, $path);
        self::assertIsString($value);

        return $value;
    }

    /**
     * One key of each item of the list at a dotted path.
     *
     * @param array<mixed> $data
     *
     * @return list<mixed>
     */
    private static function column(array $data, string $path, string $key): array
    {
        $items = self::at($data, $path);
        self::assertIsArray($items);

        return array_values(array_map(static function (mixed $item) use ($key): mixed {
            self::assertIsArray($item);

            return $item[$key] ?? null;
        }, $items));
    }

    private function initialize(string $secret): string
    {
        $response = $this->post($secret, [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1']],
        ]);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $session = (string) $response->headers->get('Mcp-Session-Id');
        $this->post($secret, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $session);

        return $session;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function post(?string $secret, array $payload, ?string $session = null): Response
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream'];
        if (null !== $secret) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$secret;
        }
        if (null !== $session) {
            $server['HTTP_MCP_SESSION_ID'] = $session;
        }
        $this->client->request('POST', '/mcp', server: $server, content: json_encode($payload, \JSON_THROW_ON_ERROR));

        return $this->client->getResponse();
    }
}
