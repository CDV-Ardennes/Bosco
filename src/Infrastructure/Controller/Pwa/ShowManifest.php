<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Pwa;

use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The web app manifest of the instance, so that a phone can install Bosco (ADR 0025). The start URL sends the user to
 * their dashboard, or to the login form. The colours are the rail and the ground of the light theme (tokens.css).
 */
#[Route('/manifest.webmanifest', name: 'pwa_manifest', methods: ['GET'])]
final readonly class ShowManifest
{
    public function __construct(private Packages $packages)
    {
    }

    public function __invoke(): JsonResponse
    {
        return new JsonResponse([
            'name' => 'Bosco',
            'short_name' => 'Bosco',
            'lang' => 'fr',
            'start_url' => '/tableau-de-bord',
            'scope' => '/',
            'display' => 'standalone',
            'theme_color' => '#104273',
            'background_color' => '#eef2f6',
            'icons' => [
                ['src' => $this->packages->getUrl('images/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => $this->packages->getUrl('images/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => $this->packages->getUrl('images/icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], headers: ['Content-Type' => 'application/manifest+json']);
    }
}
