<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Application\Inventory\ApplyEquipmentTransition as ApplyEquipmentTransitionUseCase;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(
    '/{slug}/materiel/{id}/transitions/{transition}',
    name: 'equipment_transition',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'transition' => '[a-z_]+'],
    methods: ['POST'],
)]
#[Route(
    '/{slug}/materiel/{id}/units/{unitId}/transitions/{transition}',
    name: 'equipment_unit_transition',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'unitId' => Requirement::UUID, 'transition' => '[a-z_]+'],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class ApplyEquipmentTransition
{
    public function __construct(
        private Flash $flash,
        private ApplyEquipmentTransitionUseCase $applyTransition,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, Equipment $equipment, string $transition, ?string $unitId = null, #[MapRequestPayload] ?StatusCommentPayload $payload = null): Response
    {
        try {
            $unit = null === $unitId ? null : $equipment->unit(new EquipmentUnitId($unitId));
        } catch (EquipmentException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        try {
            ($this->applyTransition)($association->id, $equipment->id, $unit?->id, $transition, $payload?->statusComment);
            $this->flash->success(null === $unit ? 'equipment.flash.state_changed' : 'equipment.flash.unit_state_changed');
        } catch (EquipmentException) {
            $this->flash->error('equipment.flash.transition_not_allowed');
        }

        return new RedirectResponse(
            $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => (string) $equipment->id]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
