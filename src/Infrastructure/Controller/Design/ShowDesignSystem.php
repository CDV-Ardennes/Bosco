<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Design;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * The style guide: every component of the design system, with sample data. DESIGN.md describes the system.
 */
#[Route('/_design', name: 'design_system', methods: ['GET'], env: ['dev', 'test'])]
final readonly class ShowDesignSystem
{
    public function __construct(private Environment $twig)
    {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->render('design/system.html.twig'));
    }
}
