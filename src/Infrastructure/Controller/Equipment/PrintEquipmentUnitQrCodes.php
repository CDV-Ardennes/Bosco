<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\Model\DefectReport;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * The sheet that prints a 40 × 40 mm sticker with the QR code of each unit of a pooled equipment (issue #36). The
 * units are the ones that have a QR code: the units that are not decommissioned. The print stylesheet hides
 * everything but the stickers.
 */
#[Route(
    '/{slug}/materiel/{id}/units/qr-codes/imprimer',
    name: 'equipment_unit_qr_codes_print',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class PrintEquipmentUnitQrCodes
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id): Response
    {
        try {
            $equipment = $this->equipmentRepository->get($association->id, new EquipmentId($id));
        } catch (EquipmentException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $units = DefectReport::reportableUnits($equipment);
        if ([] === $units) {
            throw new NotFoundHttpException('The equipment has no unit to label.');
        }

        return new Response($this->twig->render('equipment/unit_qr_codes_print.html.twig', [
            'association' => $association,
            'equipment' => $equipment,
            'units' => $units,
        ]));
    }
}
