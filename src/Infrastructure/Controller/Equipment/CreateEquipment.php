<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Application\Inventory\CreateEquipment as CreateEquipmentUseCase;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Repository\StorageLocationRepository;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Form\EquipmentData;
use App\Infrastructure\Form\EquipmentType;
use App\Infrastructure\Security\AssociationVoter;
use Psr\Clock\ClockInterface;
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
    '/{slug}/materiel/new/{categoryId}',
    name: 'equipment_create',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'categoryId' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class CreateEquipment
{
    public function __construct(
        private Flash $flash,
        private CreateEquipmentUseCase $createEquipment,
        private StorageLocationRepository $storageLocationRepository,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Association $association, Category $category, Request $request): Response
    {
        $data = new EquipmentData($category->processingMode);
        $data->inventoryEntryDate = $this->clock->now();
        $form = $this->formFactory->create(EquipmentType::class, $data, [
            'processing_mode' => $category->processingMode,
            'is_new' => true,
            'attributes' => $category->attributes,
            'storage_locations' => $this->storageLocationRepository->listByAssociation($association->id),
        ])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->state);
            $equipment = ($this->createEquipment)(
                $association->id,
                $category->id,
                $data->details(),
                $data->state,
                $data->quantity,
                $data->serialNumber,
                $data->statusComment,
                $data->attributeValues,
            );

            $this->flash->success('equipment.flash.created');

            return new RedirectResponse(
                $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => (string) $equipment->id]),
                Response::HTTP_SEE_OTHER,
            );
        }

        return new Response(
            $this->twig->render('equipment/new.html.twig', [
                'association' => $association,
                'category' => $category,
                'form' => $form->createView(),
            ]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
