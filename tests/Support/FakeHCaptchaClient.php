<?php
declare(strict_types=1);

namespace App\Tests\Support;

use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Answers the verification requests of the hCaptcha bundle instead of hcaptcha.com (ADR 0031): only the answer of the
 * test keys of hCaptcha passes.
 */
final readonly class FakeHCaptchaClient implements ClientInterface
{
    public const string VALID_RESPONSE = '10000000-aaaa-bbbb-cccc-000000000001';

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        parse_str((string) $request->getBody(), $parameters);
        $success = self::VALID_RESPONSE === ($parameters['response'] ?? null);

        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['success' => $success], \JSON_THROW_ON_ERROR));
    }
}
