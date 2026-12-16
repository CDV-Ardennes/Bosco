<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Site;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * The pricing of Bosco, open to anyone.
 */
#[Route('/tarifs', name: 'pricing', methods: ['GET'])]
final readonly class ShowPricing
{
    public function __construct(private Environment $twig)
    {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->render('site/pricing.html.twig'));
    }
}
