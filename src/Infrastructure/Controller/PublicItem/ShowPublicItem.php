<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\PublicItem;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\Model\DefectReport;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Environment;

/**
 * The public page of an equipment or of a unit, which its QR code opens (ADR 0029). Anyone can open it, without an
 * account. The page shows the name of the association, the name of the equipment, the label of the unit, the state and
 * the status comment, and the label and state of the units of a pooled equipment: nothing else.
 */
#[Route(
    '/{slug}/fiche/{id}',
    name: 'public_item',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET'],
)]
#[Route(
    '/{slug}/fiche/{id}/{unitId}',
    name: 'public_item_unit',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'unitId' => Requirement::UUID],
    methods: ['GET'],
)]
final readonly class ShowPublicItem
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private AuthorizationCheckerInterface $authorizationChecker,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id, ?string $unitId = null): Response
    {
        try {
            $equipment = $this->equipmentRepository->get($association->id, new EquipmentId($id));
            $unit = null === $unitId ? null : $equipment->unit(new EquipmentUnitId($unitId));
        } catch (EquipmentException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        // A pooled equipment has no state of its own: without a unit, the page shows no state.
        $item = $unit ?? $equipment;

        return new Response($this->twig->render('public/item.html.twig', [
            'association' => $association,
            'equipment' => $equipment,
            'unit' => $unit,
            'state' => $item->state,
            'status_comment' => $item->statusComment,
            // The page of a pooled equipment lists its units, except the decommissioned ones.
            'units' => null !== $unit ? [] : array_filter(
                $equipment->units(),
                static fn (EquipmentUnit $unit): bool => EquipmentState::Decommissioned !== $unit->state,
            ),
            'can_report' => DefectReport::canReport($equipment, $unit),
            'is_member' => $this->authorizationChecker->isGranted(AssociationVoter::MEMBER, $association),
        ]));
    }
}
