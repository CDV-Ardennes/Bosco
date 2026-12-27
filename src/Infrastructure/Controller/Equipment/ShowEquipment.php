<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route(
    '/{slug}/materiel/{id}',
    name: 'equipment_show',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ShowEquipment
{
    public function __construct(
        private EquipmentPage $equipmentPage,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, Equipment $equipment): Response
    {
        return new Response($this->twig->render('equipment/show.html.twig', $this->equipmentPage->context($association, $equipment)));
    }
}
