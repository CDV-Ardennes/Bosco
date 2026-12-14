<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * The page that prints the QR code of an equipment or of a unit on one A4 card, with a call to report a problem
 * (issue #17). The print stylesheet hides everything but the card.
 */
#[Route(
    '/{slug}/materiel/{id}/qr-code/imprimer',
    name: 'equipment_qr_code_print',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET'],
)]
#[Route(
    '/{slug}/materiel/{id}/units/{unitId}/qr-code/imprimer',
    name: 'equipment_unit_qr_code_print',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'unitId' => Requirement::UUID],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class PrintEquipmentQrCode
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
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

        return new Response($this->twig->render('equipment/qr_code_print.html.twig', [
            'association' => $association,
            'equipment' => $equipment,
            'unit' => $unit,
        ]));
    }
}
