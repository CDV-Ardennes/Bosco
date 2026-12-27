<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\UsageGuide;

use App\Application\UsageGuide\AttachUsageGuide as AttachUsageGuideUseCase;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Infrastructure\Controller\Equipment\EquipmentPage;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Form\UsageGuideData;
use App\Infrastructure\Security\UsageGuideVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * Handles the usage guide form of the equipment page, and renders that page again when the file is refused.
 */
#[Route(
    '/{slug}/materiel/{id}/notice',
    name: 'usage_guide_attach',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(UsageGuideVoter::MANAGE, subject: 'association')]
final readonly class AttachUsageGuide
{
    public function __construct(
        private AttachUsageGuideUseCase $attachUsageGuide,
        private EquipmentPage $equipmentPage,
        private Flash $flash,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, Equipment $equipment, Request $request): Response
    {
        $data = new UsageGuideData();
        $form = $this->equipmentPage->usageGuideForm($association, $equipment, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->file);
            ($this->attachUsageGuide)($association->id, $equipment->id, $data->file->getContent());

            $this->flash->success('usage_guide.flash.attached');

            return new RedirectResponse(
                $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => (string) $equipment->id]),
                Response::HTTP_SEE_OTHER,
            );
        }

        return new Response(
            $this->twig->render('equipment/show.html.twig', $this->equipmentPage->context($association, $equipment, usageGuideForm: $form)),
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
