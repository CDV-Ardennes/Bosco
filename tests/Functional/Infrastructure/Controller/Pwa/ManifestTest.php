<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Pwa;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ManifestTest extends WebTestCase
{
    public function testAVisitorWithoutASessionGetsTheManifestOfTheInstance(): void
    {
        $client = self::createClient();

        $client->request('GET', '/manifest.webmanifest');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/manifest+json');
        $manifest = $this->manifest($client);
        self::assertSame('Bosco', $manifest['name']);
        self::assertSame('Bosco', $manifest['short_name']);
        self::assertSame('fr', $manifest['lang']);
        self::assertSame('/tableau-de-bord', $manifest['start_url']);
        self::assertSame('/', $manifest['scope']);
        self::assertSame('standalone', $manifest['display']);
        self::assertSame('#104273', $manifest['theme_color']);
        self::assertSame('#eef2f6', $manifest['background_color']);
        self::assertSame(
            [['192x192', null], ['512x512', null], ['512x512', 'maskable']],
            array_map(static fn (array $icon): array => [$icon['sizes'], $icon['purpose'] ?? null], $manifest['icons']),
        );
    }

    public function testTheIconsOfTheManifestExist(): void
    {
        $client = self::createClient();

        $client->request('GET', '/manifest.webmanifest');
        $manifest = $this->manifest($client);

        foreach ($manifest['icons'] as $icon) {
            self::assertStringStartsWith('/assets/images/', $icon['src']);
            $client->request('GET', $icon['src']);
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Type', 'image/png');
        }
    }

    public function testEveryPageLinksTheManifestAndTheIcons(): void
    {
        $client = self::createClient();

        $crawler = $client->request('GET', '/connexion/echec');

        self::assertSame('/manifest.webmanifest', $crawler->filter('link[rel="manifest"]')->attr('href'));
        self::assertStringStartsWith('/assets/images/apple-touch-icon', (string) $crawler->filter('link[rel="apple-touch-icon"]')->attr('href'));
        self::assertStringStartsWith('/assets/images/favicon', (string) $crawler->filter('link[rel="icon"][type="image/svg+xml"]')->attr('href'));
        self::assertSelectorExists('meta[name="theme-color"]');
        self::assertStringContainsString('viewport-fit=cover', (string) $crawler->filter('meta[name="viewport"]')->attr('content'));
    }

    /**
     * @return array{name: string, short_name: string, lang: string, start_url: string, scope: string, display: string, theme_color: string, background_color: string, icons: list<array{src: string, sizes: string, type: string, purpose?: string}>}
     */
    private function manifest(KernelBrowser $client): array
    {
        /** @var array{name: string, short_name: string, lang: string, start_url: string, scope: string, display: string, theme_color: string, background_color: string, icons: list<array{src: string, sizes: string, type: string, purpose?: string}>} $manifest */
        $manifest = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $manifest;
    }
}
