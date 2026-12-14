<?php
declare(strict_types=1);

namespace App\Tests\Support;

use Nyholm\Psr7\Response as PsrResponse;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Sends the MCP requests of the chatbot to the kernel of the test instead of the network (ADR 0023, ADR 0024): a test
 * of a chat turn calls the real MCP server, in the transaction of the test.
 */
final readonly class KernelPsr18Client implements ClientInterface
{
    public function __construct(private HttpKernelInterface $kernel)
    {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $server = [];
        foreach ($request->getHeaders() as $name => $values) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = implode(', ', $values);
        }
        $symfonyRequest = Request::create((string) $request->getUri(), $request->getMethod(), server: $server, content: (string) $request->getBody());
        if ($request->hasHeader('Content-Type')) {
            $symfonyRequest->headers->set('Content-Type', $request->getHeaderLine('Content-Type'));
        }

        $response = $this->kernel->handle($symfonyRequest);
        if ($response instanceof StreamedResponse) {
            ob_start();
            $response->sendContent();
            $content = (string) ob_get_clean();
        } else {
            $content = (string) $response->getContent();
        }

        return new PsrResponse($response->getStatusCode(), $response->headers->allPreserveCaseWithoutCookies(), $content);
    }
}
