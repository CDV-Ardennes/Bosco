<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\DefectReport;

use App\Domain\Exception\DefectReportException;
use App\Domain\Model\Association;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\ValueObject\Id\DefectReportId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route(
    '/{slug}/signalements/{id}',
    name: 'defect_report_show',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ShowDefectReport
{
    public function __construct(
        private DefectReportRepository $defectReportRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id): Response
    {
        try {
            $report = $this->defectReportRepository->get($association->id, new DefectReportId($id));
        } catch (DefectReportException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        return new Response($this->twig->render('defect_report/show.html.twig', [
            'association' => $association,
            'report' => $report,
        ]));
    }
}
