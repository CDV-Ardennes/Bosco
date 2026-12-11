<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Admin;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route('/admin', name: 'admin_dashboard', methods: ['GET'])]
#[IsGranted('ROLE_SUPER_ADMIN')]
final readonly class ShowPlatformDashboard
{
    public function __construct(private Environment $twig)
    {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->render('admin/dashboard.html.twig'));
    }
}
