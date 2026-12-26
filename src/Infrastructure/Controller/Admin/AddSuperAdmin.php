<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Admin;

use App\Application\Member\AddSuperAdmin as AddSuperAdminUseCase;
use App\Domain\ValueObject\Email;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Form\UserEmailData;
use App\Infrastructure\Form\UserEmailType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * A super admin adds another super admin, who has no association (ADR 0035).
 */
#[Route('/admin/utilisateurs/new', name: 'admin_user_create', methods: ['GET', 'POST'])]
#[IsGranted('ROLE_SUPER_ADMIN')]
final readonly class AddSuperAdmin
{
    public function __construct(
        private Flash $flash,
        private AddSuperAdminUseCase $addSuperAdmin,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $data = new UserEmailData();
        $form = $this->formFactory->create(UserEmailType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->email);
            ($this->addSuperAdmin)(new Email($data->email));

            $this->flash->success('admin.user.flash.super_admin_added');

            return new RedirectResponse($this->urls->generate('admin_user_index'), Response::HTTP_SEE_OTHER);
        }

        return new Response(
            $this->twig->render('admin/user/new.html.twig', ['form' => $form->createView()]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
