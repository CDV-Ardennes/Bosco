<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\StorageLocation;

use App\Application\Inventory\RenameStorageLocation;
use App\Domain\Model\Association;
use App\Domain\Model\StorageLocation;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Form\StorageLocationData;
use App\Infrastructure\Form\StorageLocationType;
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
    '/{slug}/emplacements/{id}/edit',
    name: 'storage_location_edit',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class EditStorageLocation
{
    public function __construct(
        private Flash $flash,
        private RenameStorageLocation $renameStorageLocation,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, StorageLocation $location, Request $request): Response
    {
        $data = StorageLocationData::fromStorageLocation($location);
        $form = $this->formFactory->create(StorageLocationType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->name);
            ($this->renameStorageLocation)($association->id, $location->id, $data->name);

            $this->flash->success('storage_location.flash.updated');

            return new RedirectResponse(
                $this->urls->generate('storage_location_show', ['slug' => $association->slug->value, 'id' => (string) $location->id]),
                Response::HTTP_SEE_OTHER,
            );
        }

        return new Response(
            $this->twig->render('storage_location/edit.html.twig', [
                'association' => $association,
                'location' => $location,
                'form' => $form->createView(),
            ]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
