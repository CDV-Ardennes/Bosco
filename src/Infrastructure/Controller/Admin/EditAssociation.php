<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Admin;

use App\Application\Association\EditAssociation as EditAssociationUseCase;
use App\Domain\Model\Association;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Form\AssociationEditData;
use App\Infrastructure\Form\AssociationEditType;
use App\Infrastructure\Security\PlatformVoter;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * A super admin edits the name, the RNA and the SIRET of an association. The slug never changes (ADR 0003).
 */
#[Route('/admin/associations/{id}/edit', name: 'admin_association_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
#[IsGranted('ROLE_SUPER_ADMIN')]
#[IsGranted(PlatformVoter::MANAGE_ASSOCIATION, subject: 'association')]
final readonly class EditAssociation
{
    public function __construct(
        private Flash $flash,
        private EditAssociationUseCase $editAssociation,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, Request $request): Response
    {
        $data = AssociationEditData::fromAssociation($association);
        $form = $this->formFactory->create(AssociationEditType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->name);
            ($this->editAssociation)($association, $data->name, $data->toRna(), $data->toSiret());

            $this->flash->success('admin.association.flash.edited');

            return new RedirectResponse($this->urls->generate('admin_association_show', ['id' => (string) $association->id]), Response::HTTP_SEE_OTHER);
        }

        return new Response(
            $this->twig->render('admin/association/edit.html.twig', ['association' => $association, 'form' => $form->createView()]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
