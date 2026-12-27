<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\StorageLocation;

use App\Application\Inventory\CreateStorageLocation as CreateStorageLocationUseCase;
use App\Domain\Model\Association;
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

#[Route('/{slug}/emplacements/new', name: 'storage_location_new', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET', 'POST'])]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class CreateStorageLocation
{
    public function __construct(
        private Flash $flash,
        private CreateStorageLocationUseCase $createStorageLocation,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, Request $request): Response
    {
        $data = new StorageLocationData($association->id);
        $form = $this->formFactory->create(StorageLocationType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->name);
            ($this->createStorageLocation)($association->id, $data->name);

            $this->flash->success('storage_location.flash.created');

            return new RedirectResponse(
                $this->urls->generate('storage_location_index', ['slug' => $association->slug->value]),
                Response::HTTP_SEE_OTHER,
            );
        }

        return new Response(
            $this->twig->render('storage_location/new.html.twig', ['association' => $association, 'form' => $form->createView()]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
