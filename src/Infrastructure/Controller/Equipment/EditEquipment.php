<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Application\Inventory\UpdateEquipment;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Repository\StorageLocationRepository;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Form\EquipmentData;
use App\Infrastructure\Form\EquipmentType;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route(
    '/{slug}/materiel/{id}/edit',
    name: 'equipment_edit',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class EditEquipment
{
    public function __construct(
        private Flash $flash,
        private UpdateEquipment $updateEquipment,
        private StorageLocationRepository $storageLocationRepository,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, Equipment $equipment, Request $request): Response
    {
        $data = EquipmentData::fromEquipment($equipment);
        $form = $this->formFactory->create(EquipmentType::class, $data, [
            'processing_mode' => $equipment->category->processingMode,
            'attributes' => $equipment->category->attributes,
            'storage_locations' => $this->storageLocationRepository->listByAssociation($association->id),
        ])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            ($this->updateEquipment)($association->id, $equipment->id, $data->details(), $data->quantity, $data->serialNumber, $data->attributeValues);

            $this->flash->success('equipment.flash.updated');

            return new RedirectResponse(
                $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => (string) $equipment->id]),
                Response::HTTP_SEE_OTHER,
            );
        }

        return new Response(
            $this->twig->render('equipment/edit.html.twig', [
                'association' => $association,
                'equipment' => $equipment,
                'form' => $form->createView(),
            ]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
