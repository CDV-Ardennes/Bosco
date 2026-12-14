<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Domain\Model\Association;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Valuation\AssociationValuation;
use App\Infrastructure\Security\AssociationVoter;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * The value of the equipment of the association, by category (ADR 0012).
 */
#[Route(
    '/{slug}/materiel/valorisation',
    name: 'equipment_valuation',
    requirements: ['slug' => Requirement::ASCII_SLUG],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class ShowEquipmentValuation
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private ClockInterface $clock,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association): Response
    {
        return new Response($this->twig->render('equipment/valuation.html.twig', [
            'association' => $association,
            'valuation' => AssociationValuation::of($this->equipmentRepository->listForValuation($association->id)),
            'today' => $this->clock->now(),
        ]));
    }
}
