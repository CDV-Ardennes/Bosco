<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Pwa;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * The service worker (ADR 0025). It is served from the root, so that its scope is the whole site. Its cache name
 * follows the content of the offline page: a new offline page changes the worker, and the browser installs it again.
 */
#[Route('/sw.js', name: 'pwa_service_worker', methods: ['GET'])]
final readonly class ShowServiceWorker
{
    public function __construct(private Environment $twig)
    {
    }

    public function __invoke(): Response
    {
        $version = hash('xxh3', $this->twig->render('pwa/offline.html.twig'));

        return new Response($this->twig->render('pwa/sw.js.twig', ['version' => $version]), headers: [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
