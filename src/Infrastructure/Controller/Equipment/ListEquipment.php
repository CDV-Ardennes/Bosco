<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Domain\Exception\CategoryException;
use App\Domain\Exception\StorageLocationException;
use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\Association;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\EquipmentSearch;
use App\Domain\Repository\StorageLocationRepository;
use App\Domain\ValueObject\Id\CategoryId;
use App\Domain\ValueObject\Id\StorageLocationId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route('/{slug}/materiel', name: 'equipment_index', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET'])]
#[Route(
    '/{slug}/materiel/categorie/{categoryId}',
    name: 'equipment_index_category',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'categoryId' => Requirement::UUID],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ListEquipment
{
    public const int MAX_PER_PAGE = 25;

    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private CategoryRepository $categoryRepository,
        private StorageLocationRepository $storageLocationRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(
        Association $association,
        ?string $categoryId = null,
        #[MapQueryParameter]
        string $emplacement = '',
        #[MapQueryParameter]
        int $page = 1,
    ): Response {
        $category = null;
        if (null !== $categoryId) {
            try {
                $category = $this->categoryRepository->get($association->id, new CategoryId($categoryId));
            } catch (CategoryException $e) {
                throw new NotFoundHttpException($e->getMessage(), $e);
            }
        }

        // The form sends an empty location for « Tous les emplacements ».
        try {
            $location = '' === $emplacement ? null : $this->storageLocationRepository->get($association->id, new StorageLocationId($emplacement));
        } catch (StorageLocationException|ValueObjectException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        return new Response($this->twig->render('equipment/index.html.twig', [
            'association' => $association,
            'category' => $category,
            'location' => $location,
            'locations' => $this->storageLocationRepository->listByAssociation($association->id),
            'pager' => $this->equipmentRepository->search($association->id, new EquipmentSearch($category?->id, storageLocationId: $location?->id), $page, self::MAX_PER_PAGE),
        ]));
    }
}
