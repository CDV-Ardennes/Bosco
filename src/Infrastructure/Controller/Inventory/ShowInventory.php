<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Inventory;

use App\Domain\Model\Association;
use App\Domain\Model\Inventory;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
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
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id, Inventory $inventory): Response
    {
        return new Response($this->twig->render('inventory/show.html.twig', [
            'association' => $association,
            'equipment' => $inventory->equipment,
            'inventory' => $inventory,
        ]));
    }
}
