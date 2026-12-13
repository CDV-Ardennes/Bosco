<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Inventory;

use App\Application\Inventory\CloseInventory as CloseInventoryUseCase;
use App\Domain\Exception\InventoryException;
use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\Repository\InventoryRepository;
use App\Domain\ValueObject\Id\InventoryId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Validates (closes) an inventory session.
 */
#[Route(
    '/{slug}/materiel/{id}/inventaires/{inventoryId}/close',
    name: 'inventory_close',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'inventoryId' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class CloseInventory
{
    public function __construct(
        private InventoryRepository $inventoryRepository,
        private CloseInventoryUseCase $closeInventory,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, string $id, string $inventoryId, Request $request, #[CurrentUser] User $user): Response
    {
        try {
            $inventory = $this->inventoryRepository->get($association->id, new InventoryId($inventoryId));
        } catch (InventoryException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
        if ((string) $inventory->equipment->id !== $id) {
            throw new NotFoundHttpException('The inventory belongs to another equipment.');
        }

        $session = $request->getSession();
        \assert($session instanceof FlashBagAwareSessionInterface);

        try {
            ($this->closeInventory)($association->id, $inventory->id, $user);
            $session->getFlashBag()->add('success', 'inventory.flash.closed');
        } catch (InventoryException) {
            $session->getFlashBag()->add('error', $inventory->hasDrafts() ? 'inventory.flash.drafts_remain' : 'inventory.flash.already_closed');
        }

        return new RedirectResponse($this->urls->generate('inventory_show', [
            'slug' => $association->slug->value,
            'id' => $id,
            'inventoryId' => (string) $inventory->id,
        ]), Response::HTTP_SEE_OTHER);
    }
}
