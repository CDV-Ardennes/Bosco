<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\DefectReport;

use App\Domain\Model\Association;
use App\Domain\Model\DefectReportStatus;
use App\Domain\Repository\DefectReportRepository;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * The defect reports of the association, filtered by status. The pending reports are shown by default (ADR 0017).
 */
#[Route(
    '/{slug}/signalements',
    name: 'defect_report_index',
    requirements: ['slug' => Requirement::ASCII_SLUG],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ListDefectReports
{
    public function __construct(
        private DefectReportRepository $defectReportRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(
        Association $association,
        #[MapQueryParameter(name: 'statut')]
        DefectReportStatus $status = DefectReportStatus::Pending,
    ): Response {
        return new Response($this->twig->render('defect_report/index.html.twig', [
            'association' => $association,
            'status' => $status,
            'statuses' => DefectReportStatus::cases(),
            'reports' => $this->defectReportRepository->listByAssociation($association->id, $status),
        ]));
    }
}
