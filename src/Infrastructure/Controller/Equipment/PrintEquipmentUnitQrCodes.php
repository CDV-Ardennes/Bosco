<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Infrastructure\Pdf\PdfDocuments;
use App\Infrastructure\Security\AssociationVoter;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * The PDF sheet of 40 × 40 mm stickers with the QR code of each unit of a pooled equipment (issue #36, ADR 0032). The
 * units are the ones that have a QR code: the units that are not decommissioned.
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
        private PdfDocuments $pdfDocuments,
        private SluggerInterface $slugger,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Association $association, Equipment $equipment): Response
    {
        $units = $equipment->activeUnits();
        if ([] === $units) {
            throw new NotFoundHttpException('The equipment has no unit to label.');
        }

        return $this->pdfDocuments->stream(
            template: 'equipment/unit_qr_codes_pdf.html.twig',
            context: [
                'association' => $association,
                'equipment' => $equipment,
                'units' => $units,
            ],
            fileName: 'etiquettes-'.$this->slugger->slug($equipment->name)->lower().'-'.$this->clock->now()->format('Y-m-d'),
            backUrl: $this->urlGenerator->generate('equipment_show', ['slug' => $association->slug->value, 'id' => $equipment->id]),
            backLabel: $equipment->name,
        );
    }
}
