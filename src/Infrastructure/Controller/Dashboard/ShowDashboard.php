<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Dashboard;

use App\Domain\Model\Association;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\UserRepository;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route('/{slug}/tableau-de-bord', name: 'association_dashboard', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET'])]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ShowDashboard
{
    public function __construct(
        private CategoryRepository $categoryRepository,
        private UserRepository $userRepository,
        private ClockInterface $clock,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association): Response
    {
        return new Response($this->twig->render('dashboard/show.html.twig', [
            'association' => $association,
            'categories' => $this->categoryRepository->listByAssociation($association->id),
            'member_count' => \count($this->userRepository->listByAssociation($association->id)),
            'today' => $this->clock->now(),
        ]));
    }
}
