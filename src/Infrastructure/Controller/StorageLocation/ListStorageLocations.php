<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\StorageLocation;

use App\Domain\Model\Association;
use App\Domain\Repository\StorageLocationRepository;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route('/{slug}/emplacements', name: 'storage_location_index', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET'])]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ListStorageLocations
{
    public function __construct(
        private StorageLocationRepository $storageLocationRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association): Response
    {
        return new Response($this->twig->render('storage_location/index.html.twig', [
            'association' => $association,
            'locations' => $this->storageLocationRepository->listByAssociation($association->id),
            'equipment_counts' => $this->storageLocationRepository->countEquipment($association->id),
        ]));
    }
}
