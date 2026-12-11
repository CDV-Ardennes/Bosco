<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Application\Inventory\RemoveEquipmentUnit as RemoveEquipmentUnitUseCase;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(
    '/{slug}/materiel/{id}/units/{unitId}/delete',
    name: 'equipment_unit_remove',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'unitId' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class RemoveEquipmentUnit
{
    public function __construct(
        private RemoveEquipmentUnitUseCase $removeUnit,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, string $id, string $unitId, Request $request): Response
    {
        try {
            ($this->removeUnit)($association->id, new EquipmentId($id), new EquipmentUnitId($unitId));
        } catch (EquipmentException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $session = $request->getSession();
        \assert($session instanceof FlashBagAwareSessionInterface);
        $session->getFlashBag()->add('success', 'equipment.flash.unit_removed');

        return new RedirectResponse(
            $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => $id]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
