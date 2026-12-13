<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Inventory;

use App\Domain\Exception\InventoryException;
use App\Domain\Model\Association;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\InventorySheetId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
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
        private InventoryRepository $inventoryRepository,
        private PhotoStorage $photoStorage,
    ) {
    }

    public function __invoke(Association $association, string $id, string $inventoryId, string $sheetId): Response
    {
        try {
            $inventory = $this->inventoryRepository->get($association->id, new InventoryId($inventoryId));
            $path = $inventory->sheet(new InventorySheetId($sheetId))->photoPath;
        } catch (InventoryException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
        if ((string) $inventory->equipment->id !== $id || null === $path) {
            throw new NotFoundHttpException('The sheet has no photo.');
        }

        try {
            $stream = $this->photoStorage->read($path);
            $mimeType = $this->photoStorage->mimeType($path);
        } catch (\RuntimeException $e) {
            throw new NotFoundHttpException('The photo cannot be read.', $e);
        }

        // The default Cache-Control of a response, "no-cache, private", keeps the photo out of shared caches.
        return new StreamedResponse(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, Response::HTTP_OK, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
