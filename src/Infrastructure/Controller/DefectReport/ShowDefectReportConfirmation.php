<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\DefectReport;

use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Twig\Environment;

/**
 * The public page after a defect report is sent (ADR 0017). It shows no data of the report.
 */
#[Route(
    '/{slug}/signaler/{id}/merci',
    name: 'defect_report_confirmation',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET'],
)]
final readonly class ShowDefectReportConfirmation
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, Equipment $equipment): Response
    {
        return new Response($this->twig->render('defect_report/public/confirmation.html.twig', [
            'association' => $association,
            'equipment' => $equipment,
        ]));
    }
}
