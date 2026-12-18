<?php
declare(strict_types=1);

namespace App\Tests\Support;

use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\KeyManagement\JWKFactory;
use Jose\Component\Signature\Algorithm\RS256;
use Jose\Component\Signature\JWSBuilder;
use Jose\Component\Signature\Serializer\CompactSerializer;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Clock\Clock;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Stands for Coupée, the SSO of the CDV Ardennes, in the tests of the login (ADR 0034). A recorded exchange can't be
 * replayed, because the ID token must carry the nonce of each login. This fake signs its ID tokens with a key made for
 * the test run, and serves the discovery document, the key, the token endpoint and the UserInfo endpoint.
 */
final class FakeOidcProvider
{
    public const string ISSUER = 'https://sso.test/realms/test';
    private const string CLIENT_ID = 'bosco';

    private static ?JWK $key = null;

    private string $nonce = '';

    /** @var array<string, mixed> */
    private array $claims = [];

    /**
     * Replaces the HTTP client of the authenticator in the container of the test, before the first request. Symfony
     * clears the cache of the discovery document and of the key after each test.
     */
    public static function replace(ContainerInterface $container): self
    {
        if (!$container instanceof Container) {
            throw new \LogicException('The container of the test can\'t replace a service.');
        }
        $fake = new self();
        $container->set('oidc.client', new MockHttpClient($fake->answer(...), self::ISSUER));

        return $fake;
    }

    /**
     * Opens /login, then comes back from Coupée to the check path as a person who logged in there with these claims.
     *
     * @param array<string, mixed> $claims added to, or replacing, a verified email
     */
    public function logIn(KernelBrowser $client, string $email, array $claims = []): void
    {
        $client->request('GET', '/login');
        $client->followRedirect();
        $query = $this->authorizationQuery($client);

        $this->nonce = $query['nonce'];
        $this->claims = ['sub' => hash('xxh128', $email), 'email' => $email, 'email_verified' => true, ...$claims];

        $client->request('GET', '/oidc/check', ['state' => $query['state'], 'code' => 'code']);
    }

    /**
     * @return array<string, string> the query of the authorization request, which the last response redirects to
     */
    public function authorizationQuery(KernelBrowser $client): array
    {
        $location = (string) $client->getResponse()->headers->get('Location');
        if (!str_starts_with($location, self::ISSUER.'/protocol/openid-connect/auth?')) {
            throw new \LogicException(\sprintf('The response doesn\'t redirect to Coupée, but to "%s".', $location));
        }
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);

        $parameters = [];
        foreach ($query as $name => $value) {
            if (\is_string($value)) {
                $parameters[(string) $name] = $value;
            }
        }

        return $parameters;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function answer(string $method, string $url, array $options): MockResponse
    {
        $endpoint = self::ISSUER.'/protocol/openid-connect';

        return match (strtok($url, '?')) {
            self::ISSUER.'/.well-known/openid-configuration' => self::json([
                'issuer' => self::ISSUER,
                'authorization_endpoint' => $endpoint.'/auth',
                'token_endpoint' => $endpoint.'/token',
                'userinfo_endpoint' => $endpoint.'/userinfo',
                'jwks_uri' => $endpoint.'/certs',
                'end_session_endpoint' => $endpoint.'/logout',
                'response_types_supported' => ['code'],
                'subject_types_supported' => ['public'],
                'id_token_signing_alg_values_supported' => ['RS256'],
            ]),
            $endpoint.'/certs' => self::json(['keys' => [self::key()->toPublic()->all()]]),
            $endpoint.'/token' => self::json([
                'access_token' => 'access-token',
                'token_type' => 'Bearer',
                'expires_in' => 300,
                'id_token' => $this->idToken(),
            ]),
            $endpoint.'/userinfo' => self::json($this->claims),
            default => throw new \LogicException(\sprintf('Coupée has no endpoint "%s %s".', $method, $url)),
        };
    }

    private function idToken(): string
    {
        // The clock of Symfony, which the authenticator checks the token with: a test can mock the time.
        $now = Clock::get()->now()->getTimestamp();
        $payload = json_encode([
            'iss' => self::ISSUER,
            'aud' => self::CLIENT_ID,
            'sub' => $this->claims['sub'],
            'iat' => $now,
            'exp' => $now + 300,
            'nonce' => $this->nonce,
        ], \JSON_THROW_ON_ERROR);

        $jws = new JWSBuilder(new AlgorithmManager([new RS256()]))
            ->create()
            ->withPayload($payload)
            ->addSignature(self::key(), ['alg' => 'RS256', 'kid' => 'test'])
            ->build();

        return new CompactSerializer()->serialize($jws, 0);
    }

    private static function key(): JWK
    {
        return self::$key ??= new JWKFactory()->rsa(2048, ['alg' => 'RS256', 'use' => 'sig', 'kid' => 'test']);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function json(array $data): MockResponse
    {
        return new MockResponse(json_encode($data, \JSON_THROW_ON_ERROR), ['response_headers' => ['Content-Type: application/json']]);
    }
}
