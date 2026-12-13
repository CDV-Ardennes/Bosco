<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\DefectReport;

use App\Application\DefectReport\AcknowledgeDefectReport as AcknowledgeDefectReportUseCase;
use App\Domain\Exception\DefectReportException;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\ValueObject\Id\DefectReportId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Acknowledges a report. The "put_out_of_service" field of the form puts the reported item out of service (ADR 0017).
 */
#[Route(
    '/{slug}/signalements/{id}/prendre-en-compte',
    name: 'defect_report_acknowledge',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class AcknowledgeDefectReport
{
    public function __construct(
        private DefectReportRepository $defectReportRepository,
        private AcknowledgeDefectReportUseCase $acknowledgeDefectReport,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, string $id, Request $request, #[CurrentUser] User $user): Response
    {
        try {
            $report = $this->defectReportRepository->get($association->id, new DefectReportId($id));
        } catch (DefectReportException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $session = $request->getSession();
        \assert($session instanceof FlashBagAwareSessionInterface);
        $putOutOfService = $request->getPayload()->getBoolean('put_out_of_service');

        try {
            ($this->acknowledgeDefectReport)($association->id, $report->id, $putOutOfService, $user);
            $session->getFlashBag()->add('success', $putOutOfService ? 'defect_report.flash.acknowledged_out_of_service' : 'defect_report.flash.acknowledged');
        } catch (DefectReportException|EquipmentException) {
            $session->getFlashBag()->add('error', 'defect_report.flash.acknowledge_refused');
        }

        return new RedirectResponse(
            $this->urls->generate('defect_report_show', ['slug' => $association->slug->value, 'id' => (string) $report->id]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
