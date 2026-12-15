<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Pwa;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ServiceWorkerTest extends WebTestCase
{
    public function testAVisitorWithoutASessionGetsTheServiceWorkerFromTheRoot(): void
    {
        $client = self::createClient();

        $client->request('GET', '/sw.js');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/javascript; charset=UTF-8');
        // The browser checks for a new worker at each navigation.
        self::assertResponseHeaderSame('Cache-Control', 'no-cache, private');
        $script = (string) $client->getResponse()->getContent();
        self::assertStringContainsString("const OFFLINE_URL = '\\/offline';", $script);
        self::assertMatchesRegularExpression("/const CACHE = 'bosco-offline-[0-9a-f]{16}';/", $script);
    }
}
