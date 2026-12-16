<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Inventory;

use App\Domain\Exception\InventoryException;
use App\Domain\Model\Association;
use App\Domain\Model\Inventory;
use App\Domain\ValueObject\Id\InventorySheetId;
use App\Infrastructure\Controller\PhotoResponse;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Serves the photo of a sheet to the members of the association only (ADR 0014). The storage is never public.
 */
#[Route(
    '/{slug}/materiel/{id}/inventaires/{inventoryId}/fiches/{sheetId}/photo',
    name: 'inventory_sheet_photo',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'inventoryId' => Requirement::UUID, 'sheetId' => Requirement::UUID],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ShowInventorySheetPhoto
{
    public function __construct(
        private PhotoResponse $photoResponse,
    ) {
    }

    public function __invoke(Association $association, Inventory $inventory, string $sheetId): Response
    {
        try {
            $path = $inventory->sheet(new InventorySheetId($sheetId))->photoPath;
        } catch (InventoryException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        return $this->photoResponse->of($path);
    }
}
