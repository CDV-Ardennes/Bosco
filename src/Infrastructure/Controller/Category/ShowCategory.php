<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Category;

use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\EquipmentSearch;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route(
    '/{slug}/categories/{id}',
    name: 'category_show',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ShowCategory
{
    /** The page shows the first equipment of the category, and links to the full list beyond. */
    public const int EQUIPMENT_SHOWN = 10;

    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, Category $category): Response
    {
        return new Response($this->twig->render('category/show.html.twig', [
            'association' => $association,
            'category' => $category,
            'equipment_pager' => $this->equipmentRepository->search($association->id, new EquipmentSearch($category->id), 1, self::EQUIPMENT_SHOWN),
        ]));
    }
}
