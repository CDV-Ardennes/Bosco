<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Help;

use App\Infrastructure\Help\HelpSection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * The list of the help sections, open to anyone.
 */
#[Route('/aide', name: 'help', methods: ['GET'])]
final readonly class ShowHelp
{
    public function __construct(private Environment $twig)
    {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->render('help/index.html.twig', ['sections' => HelpSection::cases()]));
    }
}
