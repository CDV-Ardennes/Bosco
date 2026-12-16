<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Contact;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * The public page after a message of the contact form is sent (ADR 0031).
 */
#[Route('/contact/merci', name: 'contact_confirmation', methods: ['GET'])]
final readonly class ShowContactConfirmation
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->render('contact/confirmation.html.twig'));
    }
}
