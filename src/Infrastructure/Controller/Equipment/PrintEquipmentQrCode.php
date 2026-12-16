<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Infrastructure\Pdf\PdfDocuments;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * The PDF document that prints the QR code of an equipment or of a unit on one A4 card, with a call to report a
 * problem (issue #17, ADR 0032).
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
        private PdfDocuments $pdfDocuments,
        private SluggerInterface $slugger,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function __invoke(Association $association, Equipment $equipment, ?string $unitId = null): Response
    {
        try {
            $unit = null === $unitId ? null : $equipment->unit(new EquipmentUnitId($unitId));
        } catch (EquipmentException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $name = null === $unit ? $equipment->name : $equipment->name.' '.$unit->label;

        return $this->pdfDocuments->stream(
            template: 'equipment/qr_code_pdf.html.twig',
            context: [
                'association' => $association,
                'equipment' => $equipment,
                'unit' => $unit,
            ],
            fileName: 'qr-code-'.$this->slugger->slug($name)->lower(),
            backUrl: $this->urlGenerator->generate('equipment_show', ['slug' => $association->slug->value, 'id' => $equipment->id]),
            backLabel: $equipment->name,
        );
    }
}
