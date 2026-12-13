<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Domain\Model\Association;
use App\Domain\Repository\CategoryRepository;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * The first step of the creation: the category gives the processing mode, and the mode gives the fields of the form.
 */
#[Route('/{slug}/materiel/new', name: 'equipment_new', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET'])]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ChooseEquipmentCategory
{
    public function __construct(
        private CategoryRepository $categoryRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association): Response
    {
        return new Response($this->twig->render('equipment/choose_category.html.twig', [
            'association' => $association,
            'categories' => $this->categoryRepository->listByAssociation($association->id),
        ]));
    }
}
