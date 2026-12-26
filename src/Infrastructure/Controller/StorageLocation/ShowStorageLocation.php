<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\StorageLocation;

use App\Domain\Model\Association;
use App\Domain\Model\StorageLocation;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\EquipmentSearch;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route(
    '/{slug}/emplacements/{id}',
    name: 'storage_location_show',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ShowStorageLocation
{
    public const int MAX_PER_PAGE = 25;

    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, StorageLocation $location, #[MapQueryParameter] int $page = 1): Response
    {
        return new Response($this->twig->render('storage_location/show.html.twig', [
            'association' => $association,
            'location' => $location,
            'pager' => $this->equipmentRepository->search($association->id, new EquipmentSearch(storageLocationId: $location->id), $page, self::MAX_PER_PAGE),
            'item_count' => $this->equipmentRepository->countItemsInStorageLocation($association->id, $location->id),
        ]));
    }
}
