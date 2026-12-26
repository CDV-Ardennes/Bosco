<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Admin;

use App\Domain\Model\Association;
use App\Domain\Repository\ChatUsageRepository;
use App\Domain\Repository\UserRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * The page of an association for the super admins: its fields, its users, its chat quota and the actions (ADR 0035).
 */
#[Route('/admin/associations/{id}', name: 'admin_association_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
#[IsGranted('ROLE_SUPER_ADMIN')]
final readonly class ShowAssociation
{
    public function __construct(
        private UserRepository $userRepository,
        private ChatUsageRepository $chatUsageRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association): Response
    {
        return new Response($this->twig->render('admin/association/show.html.twig', [
            'association' => $association,
            'users' => $this->userRepository->listByAssociation($association->id),
            'chat_usage' => $this->chatUsageRepository->totalForAssociation($association->id),
        ]));
    }
}
