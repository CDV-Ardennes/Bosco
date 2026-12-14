<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Category;

use App\Domain\Exception\CategoryException;
use App\Domain\Model\Association;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\CategoryId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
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
        private CategoryRepository $categoryRepository,
        private EquipmentRepository $equipmentRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id): Response
    {
        try {
            $category = $this->categoryRepository->get($association->id, new CategoryId($id));
        } catch (CategoryException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        return new Response($this->twig->render('category/show.html.twig', [
            'association' => $association,
            'category' => $category,
            'equipment_pager' => $this->equipmentRepository->paginateByAssociation($association->id, $category->id, 1, self::EQUIPMENT_SHOWN),
        ]));
    }
}
