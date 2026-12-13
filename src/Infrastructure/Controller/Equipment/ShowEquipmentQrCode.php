<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Infrastructure\Security\AssociationVoter;
use Endroid\QrCode\Builder\BuilderInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The SVG QR code that opens the public defect report form of an equipment or of a unit (ADR 0017). Members print it
 * and stick it on the item. The image is generated on each request, and nothing is stored.
 */
#[Route(
    '/{slug}/materiel/{id}/qr-code',
    name: 'equipment_qr_code',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET'],
)]
#[Route(
    '/{slug}/materiel/{id}/units/{unitId}/qr-code',
    name: 'equipment_unit_qr_code',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'unitId' => Requirement::UUID],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ShowEquipmentQrCode
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private BuilderInterface $svgQrCodeBuilder,
        private UrlGeneratorInterface $urls,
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

        $parameters = ['slug' => $association->slug->value, 'id' => (string) $equipment->id];
        $url = null === $unit
            ? $this->urls->generate('defect_report_new', $parameters, UrlGeneratorInterface::ABSOLUTE_URL)
            : $this->urls->generate('defect_report_new_unit', $parameters + ['unitId' => (string) $unit->id], UrlGeneratorInterface::ABSOLUTE_URL);
        $result = $this->svgQrCodeBuilder->build(data: $url);

        return new Response($result->getString(), Response::HTTP_OK, [
            'Content-Type' => $result->getMimeType(),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
