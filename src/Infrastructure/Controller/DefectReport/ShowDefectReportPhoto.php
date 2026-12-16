<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\DefectReport;

use App\Domain\Model\Association;
use App\Domain\Model\DefectReport;
use App\Infrastructure\Controller\PhotoResponse;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Serves the photo of a defect report to the members of the association only (ADR 0017). The storage is never public.
 */
#[Route(
    '/{slug}/signalements/{id}/photo',
    name: 'defect_report_photo',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ShowDefectReportPhoto
{
    public function __construct(
        private PhotoResponse $photoResponse,
    ) {
    }

    public function __invoke(Association $association, DefectReport $report): Response
    {
        return $this->photoResponse->of($report->photoPath);
    }
}
