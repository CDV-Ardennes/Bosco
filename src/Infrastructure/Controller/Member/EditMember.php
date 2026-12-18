<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Member;

use App\Application\Member\ChangeMemberRole;
use App\Domain\Exception\UserException;
use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Form\MemberRoleData;
use App\Infrastructure\Form\MemberRoleType;
use App\Infrastructure\Security\AssociationVoter;
use App\Infrastructure\Security\MemberVoter;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * A member of the association, and the change of their role. Every admin sees the page, but only an admin outside the
 * demo changes the role (MemberVoter), and never their own.
 */
#[Route(
    '/{slug}/membres/{id}',
    name: 'member_edit',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class EditMember
{
    public function __construct(
        private Flash $flash,
        private ChangeMemberRole $changeMemberRole,
        private FormFactoryInterface $formFactory,
        private AuthorizationCheckerInterface $authorizationChecker,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, User $member, Request $request, #[CurrentUser] User $user): Response
    {
        $data = new MemberRoleData($member->role);
        $form = $this->formFactory->create(MemberRoleType::class, $data)->handleRequest($request);

        if ($form->isSubmitted()) {
            if (!$this->authorizationChecker->isGranted(MemberVoter::MANAGE, $association)) {
                throw new AccessDeniedException();
            }

            if ($form->isValid()) {
                \assert(null !== $data->role);
                try {
                    ($this->changeMemberRole)($association->id, $user->id, $member->id, $data->role);
                    $this->flash->success('member.flash.role_changed');
                } catch (UserException) {
                    $this->flash->error($member->id->equals($user->id) ? 'member.flash.own_role' : 'member.flash.last_admin');
                }

                return new RedirectResponse(
                    $this->urls->generate('member_edit', ['slug' => $association->slug->value, 'id' => (string) $member->id]),
                    Response::HTTP_SEE_OTHER,
                );
            }
        }

        return new Response(
            $this->twig->render('member/edit.html.twig', [
                'association' => $association,
                'member' => $member,
                'form' => $form->createView(),
            ]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
