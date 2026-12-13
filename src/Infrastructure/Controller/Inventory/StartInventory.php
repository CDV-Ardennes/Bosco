<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Inventory;

use App\Application\Inventory\StartInventory as StartInventoryUseCase;
use App\Domain\Exception\EquipmentException;
use App\Domain\Exception\InventoryException;
use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\ValueObject\Id\EquipmentId;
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
 * Starts an inventory session of the equipment, or resumes the session in progress.
 */
#[Route(
    '/{slug}/materiel/{id}/inventaires',
    name: 'inventory_start',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class StartInventory
{
    public function __construct(
        private StartInventoryUseCase $startInventory,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, string $id, Request $request, #[CurrentUser] User $user): Response
    {
        try {
            $inventory = ($this->startInventory)($association->id, new EquipmentId($id), $user);
        } catch (EquipmentException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        } catch (InventoryException) {
            $session = $request->getSession();
            \assert($session instanceof FlashBagAwareSessionInterface);
            $session->getFlashBag()->add('error', 'inventory.flash.cannot_start');

            return new RedirectResponse(
                $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => $id]),
                Response::HTTP_SEE_OTHER,
            );
        }

        return new RedirectResponse(
            $this->urls->generate('inventory_show', ['slug' => $association->slug->value, 'id' => $id, 'inventoryId' => (string) $inventory->id]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
