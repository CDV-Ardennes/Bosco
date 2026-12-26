<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\StorageLocation;

use App\Application\Inventory\DeleteStorageLocation as DeleteStorageLocationUseCase;
use App\Domain\Exception\StorageLocationInUse;
use App\Domain\Model\Association;
use App\Domain\Model\StorageLocation;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The forms use the stateless token "submit" (config/packages/form.yaml), and so does this action.
#[Route(
    '/{slug}/emplacements/{id}/delete',
    name: 'storage_location_delete',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class DeleteStorageLocation
{
    public function __construct(
        private Flash $flash,
        private DeleteStorageLocationUseCase $deleteStorageLocation,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, StorageLocation $location): Response
    {
        try {
            ($this->deleteStorageLocation)($association->id, $location->id);
        } catch (StorageLocationInUse) {
            // The page of the location says how many items use it.
            $this->flash->error('storage_location.flash.in_use');

            return new RedirectResponse(
                $this->urls->generate('storage_location_show', ['slug' => $association->slug->value, 'id' => (string) $location->id]),
                Response::HTTP_SEE_OTHER,
            );
        }

        $this->flash->success('storage_location.flash.deleted');

        return new RedirectResponse(
            $this->urls->generate('storage_location_index', ['slug' => $association->slug->value]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
