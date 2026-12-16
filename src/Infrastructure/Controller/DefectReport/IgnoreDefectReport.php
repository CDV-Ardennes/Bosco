<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\DefectReport;

use App\Application\DefectReport\IgnoreDefectReport as IgnoreDefectReportUseCase;
use App\Domain\Exception\DefectReportException;
use App\Domain\Model\Association;
use App\Domain\Model\DefectReport;
use App\Domain\Model\User;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(
    '/{slug}/signalements/{id}/ignorer',
    name: 'defect_report_ignore',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class IgnoreDefectReport
{
    public function __construct(
        private Flash $flash,
        private IgnoreDefectReportUseCase $ignoreDefectReport,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, DefectReport $report, #[CurrentUser] User $user): Response
    {
        try {
            ($this->ignoreDefectReport)($association->id, $report->id, $user);
            $this->flash->success('defect_report.flash.ignored');
        } catch (DefectReportException) {
            $this->flash->error('defect_report.flash.already_processed');
        }

        return new RedirectResponse(
            $this->urls->generate('defect_report_show', ['slug' => $association->slug->value, 'id' => (string) $report->id]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
