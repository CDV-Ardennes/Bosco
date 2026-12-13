<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Inventory;

use App\Domain\Exception\InventoryException;
use App\Domain\Model\Association;
use App\Domain\Repository\InventoryRepository;
use App\Domain\ValueObject\Id\InventoryId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route(
    '/{slug}/materiel/{id}/inventaires/{inventoryId}',
    name: 'inventory_show',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'inventoryId' => Requirement::UUID],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ShowInventory
{
    public function __construct(
        private InventoryRepository $inventoryRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id, string $inventoryId): Response
    {
        try {
            $inventory = $this->inventoryRepository->get($association->id, new InventoryId($inventoryId));
        } catch (InventoryException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
        if ((string) $inventory->equipment->id !== $id) {
            throw new NotFoundHttpException('The inventory belongs to another equipment.');
        }

        return new Response($this->twig->render('inventory/show.html.twig', [
            'association' => $association,
            'equipment' => $inventory->equipment,
            'inventory' => $inventory,
        ]));
    }
}
