<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Admin;

use App\Application\Association\RegisterAssociation;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Form\AssociationData;
use App\Infrastructure\Form\AssociationType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * A super admin creates an association with its first admin (ADR 0035).
 */
#[Route('/admin/associations/new', name: 'admin_association_create', methods: ['GET', 'POST'])]
#[IsGranted('ROLE_SUPER_ADMIN')]
final readonly class CreateAssociation
{
    public function __construct(
        private Flash $flash,
        private RegisterAssociation $registerAssociation,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $data = new AssociationData();
        $form = $this->formFactory->create(AssociationType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->name && null !== $data->adminEmail);
            $association = ($this->registerAssociation)(
                $data->name,
                new Email($data->adminEmail),
                null === $data->slug ? null : new Slug($data->slug),
                $data->toRna(),
                $data->toSiret(),
            );

            $this->flash->success('admin.association.flash.created');

            return new RedirectResponse($this->urls->generate('admin_association_show', ['id' => (string) $association->id]), Response::HTTP_SEE_OTHER);
        }

        return new Response(
            $this->twig->render('admin/association/new.html.twig', ['form' => $form->createView()]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
