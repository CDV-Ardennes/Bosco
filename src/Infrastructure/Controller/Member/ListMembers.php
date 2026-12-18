<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Member;

use App\Domain\Model\Association;
use App\Domain\Repository\UserRepository;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * The members of the association, for its admins (ADR 0011).
 */
#[Route('/{slug}/membres', name: 'member_index', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET'])]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class ListMembers
{
    public function __construct(
        private UserRepository $userRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association): Response
    {
        return new Response($this->twig->render('member/index.html.twig', [
            'association' => $association,
            'members' => $this->userRepository->listByAssociation($association->id),
        ]));
    }
}
