<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Inventory;

use App\Application\Inventory\DeleteInventorySheet as DeleteInventorySheetUseCase;
use App\Domain\Exception\InventoryException;
use App\Domain\Model\Association;
use App\Domain\Repository\InventoryRepository;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\InventorySheetId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(
    '/{slug}/materiel/{id}/inventaires/{inventoryId}/fiches/{sheetId}/delete',
    name: 'inventory_sheet_delete',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'inventoryId' => Requirement::UUID, 'sheetId' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class DeleteInventorySheet
{
    public function __construct(
        private InventoryRepository $inventoryRepository,
        private DeleteInventorySheetUseCase $deleteSheet,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, string $id, string $inventoryId, string $sheetId, Request $request): Response
    {
        try {
            $inventory = $this->inventoryRepository->get($association->id, new InventoryId($inventoryId));
            $sheet = $inventory->sheet(new InventorySheetId($sheetId));
        } catch (InventoryException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
        if ((string) $inventory->equipment->id !== $id) {
            throw new NotFoundHttpException('The inventory belongs to another equipment.');
        }

        $session = $request->getSession();
        \assert($session instanceof FlashBagAwareSessionInterface);

        try {
            ($this->deleteSheet)($association->id, $inventory->id, $sheet->id);
            $session->getFlashBag()->add('success', 'inventory.flash.sheet_deleted');
        } catch (InventoryException) {
            $session->getFlashBag()->add('error', 'inventory.flash.sheet_not_deleted');
        }

        return new RedirectResponse($this->urls->generate('inventory_show', [
            'slug' => $association->slug->value,
            'id' => $id,
            'inventoryId' => (string) $inventory->id,
        ]), Response::HTTP_SEE_OTHER);
    }
}
