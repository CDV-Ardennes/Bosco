<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Help;

use App\Infrastructure\Help\HelpSection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * How to use one part of Bosco, open to anyone. The priority puts "/aide/materiel" before "/{slug}/materiel".
 */
#[Route('/aide/{section}', name: 'help_section', methods: ['GET'], priority: 1)]
final readonly class ShowHelpSection
{
    public function __construct(private Environment $twig)
    {
    }

    public function __invoke(HelpSection $section): Response
    {
        return new Response($this->twig->render('help/section/'.$section->value.'.html.twig', [
            'section' => $section,
            'sections' => HelpSection::cases(),
        ]));
    }
}
