<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\DefectReport;

use App\Domain\Exception\DefectReportException;
use App\Domain\Model\Association;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Id\DefectReportId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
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
        private DefectReportRepository $defectReportRepository,
        private PhotoStorage $photoStorage,
    ) {
    }

    public function __invoke(Association $association, string $id): Response
    {
        try {
            $path = $this->defectReportRepository->get($association->id, new DefectReportId($id))->photoPath;
        } catch (DefectReportException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
        if (null === $path) {
            throw new NotFoundHttpException('The defect report has no photo.');
        }

        try {
            $stream = $this->photoStorage->read($path);
            $mimeType = $this->photoStorage->mimeType($path);
        } catch (\RuntimeException $e) {
            throw new NotFoundHttpException('The photo cannot be read.', $e);
        }

        // The default Cache-Control of a response, "no-cache, private", keeps the photo out of shared caches.
        return new StreamedResponse(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, Response::HTTP_OK, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
