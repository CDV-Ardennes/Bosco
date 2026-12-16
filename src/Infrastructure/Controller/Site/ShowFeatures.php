<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Site;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * The features of Bosco, with a screenshot of each one, open to anyone.
 */
#[Route('/fonctionnalites', name: 'features', methods: ['GET'])]
final readonly class ShowFeatures
{
    public function __construct(private Environment $twig)
    {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->render('site/features.html.twig'));
    }
}
