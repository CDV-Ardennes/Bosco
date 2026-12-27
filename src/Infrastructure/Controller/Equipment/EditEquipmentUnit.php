<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Application\Inventory\UpdateEquipmentUnit;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Repository\StorageLocationRepository;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Form\EquipmentUnitEditData;
use App\Infrastructure\Form\EquipmentUnitType;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * Changes the price at arrival, the location, the notes and the attribute values of a unit of a pooled equipment.
 */
#[Route(
    '/{slug}/materiel/{id}/units/{unitId}/modifier',
    name: 'equipment_unit_edit',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'unitId' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class EditEquipmentUnit
{
    public function __construct(
        private Flash $flash,
        private UpdateEquipmentUnit $updateEquipmentUnit,
        private StorageLocationRepository $storageLocationRepository,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, Equipment $equipment, string $unitId, Request $request): Response
    {
        try {
            $unit = $equipment->unit(new EquipmentUnitId($unitId));
        } catch (EquipmentException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $data = EquipmentUnitEditData::fromUnit($unit);
        $form = $this->formFactory->createNamed('equipment_unit_edit', EquipmentUnitType::class, $data, [
            'is_new' => false,
            'attributes' => $equipment->category->attributes,
            'storage_locations' => $this->storageLocationRepository->listByAssociation($association->id),
            'inherited_attribute_values' => $equipment->attributeValues,
        ])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            ($this->updateEquipmentUnit)($association->id, $equipment->id, $unit->id, $data->priceAtArrival, $data->notes, $data->storageLocation, $data->locationDetail, $data->attributeValues);

            $this->flash->success('equipment.flash.unit_updated');

            return new RedirectResponse(
                $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => (string) $equipment->id]),
                Response::HTTP_SEE_OTHER,
            );
        }

        return new Response(
            $this->twig->render('equipment/unit_edit.html.twig', [
                'association' => $association,
                'equipment' => $equipment,
                'unit' => $unit,
                'form' => $form->createView(),
            ]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
