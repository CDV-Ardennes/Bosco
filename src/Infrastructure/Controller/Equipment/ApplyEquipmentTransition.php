<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Application\Inventory\ApplyEquipmentTransition as ApplyEquipmentTransitionUseCase;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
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
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class ApplyEquipmentTransition
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private ApplyEquipmentTransitionUseCase $applyTransition,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, string $id, string $transition, Request $request, #[MapRequestPayload] ?StatusCommentPayload $payload = null): Response
    {
        try {
            $equipment = $this->equipmentRepository->get($association->id, new EquipmentId($id));
        } catch (EquipmentException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $session = $request->getSession();
        \assert($session instanceof FlashBagAwareSessionInterface);

        try {
            ($this->applyTransition)($association->id, $equipment->id, $transition, $payload?->statusComment);
            $session->getFlashBag()->add('success', 'equipment.flash.state_changed');
        } catch (EquipmentException) {
            $session->getFlashBag()->add('error', 'equipment.flash.transition_not_allowed');
        }

        return new RedirectResponse(
            $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => (string) $equipment->id]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
