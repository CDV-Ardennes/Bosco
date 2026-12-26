<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Admin;

use App\Application\Member\AddMember;
use App\Domain\Model\Association;
use App\Domain\ValueObject\Email;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Form\MemberData;
use App\Infrastructure\Form\MemberType;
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
 * A super admin adds a member or an admin to an active association (ADR 0035).
 */
#[Route('/admin/associations/{id}/membres/new', name: 'admin_association_member_create', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
#[IsGranted('ROLE_SUPER_ADMIN')]
#[IsGranted(PlatformVoter::ADD_MEMBER, subject: 'association')]
final readonly class AddAssociationMember
{
    public function __construct(
        private Flash $flash,
        private AddMember $addMember,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, Request $request): Response
    {
        $data = new MemberData();
        $form = $this->formFactory->create(MemberType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->email && null !== $data->role);
            ($this->addMember)($association, new Email($data->email), $data->role);

            $this->flash->success('member.flash.added');

            return new RedirectResponse($this->urls->generate('admin_association_show', ['id' => (string) $association->id]), Response::HTTP_SEE_OTHER);
        }

        return new Response(
            $this->twig->render('admin/association/new_member.html.twig', ['association' => $association, 'form' => $form->createView()]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
