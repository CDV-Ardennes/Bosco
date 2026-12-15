<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Pwa;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class OfflinePageTest extends WebTestCase
{
    public function testAVisitorWithoutASessionGetsTheOfflinePage(): void
    {
        $client = self::createClient();

        $crawler = $client->request('GET', '/offline');

        self::assertResponseIsSuccessful();
        self::assertPageTitleSame('Hors connexion | Bosco');
        self::assertSelectorTextSame('h1', 'Hors connexion');
        self::assertSelectorTextContains('main', 'Bosco a besoin d’une connexion à Internet.');
        self::assertSelectorTextSame('button[type="button"]', 'Réessayer');
        // The service worker doesn't cache the assets: the page must not need them.
        self::assertCount(0, $crawler->filter('link[rel="stylesheet"], script[src], img'));
    }
}
