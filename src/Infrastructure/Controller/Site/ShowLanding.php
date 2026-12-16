<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Site;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * The landing page of Bosco, open to anyone (ADR 0032).
 */
#[Route('/', name: 'landing', methods: ['GET'])]
final readonly class ShowLanding
{
    public function __construct(private Environment $twig)
    {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->render('site/landing.html.twig'));
    }
}
