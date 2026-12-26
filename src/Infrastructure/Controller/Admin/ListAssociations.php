<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Admin;

use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\ChatUsageRepository;
use App\Domain\Repository\UserRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route('/admin/associations', name: 'admin_association_index', methods: ['GET'])]
#[IsGranted('ROLE_SUPER_ADMIN')]
final readonly class ListAssociations
{
    public function __construct(
        private AssociationRepository $associationRepository,
        private ChatUsageRepository $chatUsageRepository,
        private UserRepository $userRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->render('admin/association/index.html.twig', [
            'associations' => $this->associationRepository->listAll(),
            'user_counts' => $this->userRepository->countByAssociation(),
            'chat_usage' => $this->chatUsageRepository->totalsByAssociation(),
        ]));
    }
}
