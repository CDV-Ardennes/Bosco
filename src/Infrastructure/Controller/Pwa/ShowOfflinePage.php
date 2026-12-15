<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Pwa;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * The page that the service worker shows when the network is down (ADR 0025). The worker caches it at install.
 */
#[Route('/offline', name: 'pwa_offline', methods: ['GET'])]
final readonly class ShowOfflinePage
{
    public function __construct(private Environment $twig)
    {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->render('pwa/offline.html.twig'));
    }
}
