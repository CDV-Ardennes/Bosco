<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\DefectReport;

use App\Application\DefectReport\SubmitDefectReport;
use App\Application\Photo\PhotoUpload;
use App\Domain\Exception\DefectReportException;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\Model\DefectReport;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Infrastructure\Form\DefectReportData;
use App\Infrastructure\Form\DefectReportType;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The public defect report form, opened from the QR code of an equipment or of a unit (ADR 0017). Anyone can open it,
 * without an account. The page shows the name of the association, the name of the equipment and, for a pooled
 * equipment, the units that are not decommissioned: nothing else.
 */
#[Route(
    '/{slug}/signaler/{id}',
    name: 'defect_report_new',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[Route(
    '/{slug}/signaler/{id}/{unitId}',
    name: 'defect_report_new_unit',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'unitId' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
final readonly class ReportDefect
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private SubmitDefectReport $submitDefectReport,
        #[Target('defect_report')]
        private RateLimiterFactoryInterface $rateLimiterFactory,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id, Request $request, ?string $unitId = null): Response
    {
        [$equipment, $unit] = $this->load($association, $id, $unitId);
        $context = ['association' => $association, 'equipment' => $equipment, 'unit' => $unit];

        if (!DefectReport::canReport($equipment, $unit)) {
            return new Response(
                $this->twig->render('defect_report/public/blocked.html.twig', $context),
                $request->isMethod('POST') ? Response::HTTP_CONFLICT : Response::HTTP_OK,
            );
        }

        if ($request->isMethod('POST') && !$this->rateLimiterFactory->create($request->getClientIp())->consume()->isAccepted()) {
            return new Response($this->twig->render('defect_report/public/rate_limited.html.twig', $context), Response::HTTP_TOO_MANY_REQUESTS);
        }

        $data = new DefectReportData();
        $data->unit = $unit;
        $units = null === $unit ? DefectReport::reportableUnits($equipment) : [];
        $form = $this->formFactory->create(DefectReportType::class, $data, [
            'units' => [] === $units ? null : $units,
        ])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->title && null !== $data->description);
            $photo = null === $data->photo ? null : new PhotoUpload(
                fopen($data->photo->getPathname(), 'r') ?: throw new \RuntimeException('The uploaded photo cannot be read.'),
                $data->photo->guessExtension() ?? $data->photo->getClientOriginalExtension(),
            );

            try {
                ($this->submitDefectReport)($association->id, $equipment->id, $data->unit?->id, $data->title, $data->description, $data->reporter(), $photo);

                return new RedirectResponse($this->urls->generate('defect_report_confirmation', [
                    'slug' => $association->slug->value,
                    'id' => (string) $equipment->id,
                ]), Response::HTTP_SEE_OTHER);
            } catch (DefectReportException|EquipmentException) {
                $form->addError(new FormError($this->translator->trans('defect_report.public.refused')));
            } finally {
                if (null !== $photo) {
                    fclose($photo->contents);
                }
            }
        }

        return new Response(
            $this->twig->render('defect_report/public/new.html.twig', $context + ['form' => $form->createView()]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }

    /**
     * @return array{Equipment, ?EquipmentUnit}
     */
    private function load(Association $association, string $id, ?string $unitId): array
    {
        try {
            $equipment = $this->equipmentRepository->get($association->id, new EquipmentId($id));

            return [$equipment, null === $unitId ? null : $equipment->unit(new EquipmentUnitId($unitId))];
        } catch (EquipmentException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
    }
}
