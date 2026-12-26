<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Admin;

use App\Application\Member\ChangeMemberRole;
use App\Application\Member\ChangeUserEmail;
use App\Domain\Exception\UserException;
use App\Domain\Model\User;
use App\Domain\ValueObject\Email;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Form\MemberRoleData;
use App\Infrastructure\Form\MemberRoleType;
use App\Infrastructure\Form\UserEmailData;
use App\Infrastructure\Form\UserEmailType;
use App\Infrastructure\Security\PlatformVoter;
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
 * The page of a user, with one form for the role and one for the email (ADR 0035). A super admin has no role form: their
 * role never changes. The super admins see the users of the demo, but can't change them (PlatformVoter).
 */
#[Route('/admin/utilisateurs/{id}', name: 'admin_user_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
#[IsGranted('ROLE_SUPER_ADMIN')]
final readonly class EditUser
{
    public function __construct(
        private Flash $flash,
        private ChangeMemberRole $changeMemberRole,
        private ChangeUserEmail $changeUserEmail,
        private FormFactoryInterface $formFactory,
        private AuthorizationCheckerInterface $authorizationChecker,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(User $member, Request $request, #[CurrentUser] User $user): Response
    {
        if ($request->isMethod('POST') && !$this->authorizationChecker->isGranted(PlatformVoter::MANAGE_USER, $member)) {
            throw new AccessDeniedException();
        }

        $roleData = new MemberRoleData($member->role);
        $roleForm = null === $member->association ? null : $this->formFactory->create(MemberRoleType::class, $roleData)->handleRequest($request);
        $emailData = UserEmailData::fromUser($member);
        $emailForm = $this->formFactory->create(UserEmailType::class, $emailData)->handleRequest($request);
        $done = new RedirectResponse($this->urls->generate('admin_user_edit', ['id' => (string) $member->id]), Response::HTTP_SEE_OTHER);

        if (true === $roleForm?->isSubmitted() && $roleForm->isValid()) {
            \assert(null !== $roleData->role);
            try {
                ($this->changeMemberRole)($user, $member, $roleData->role);
                $this->flash->success('member.flash.role_changed');
            } catch (UserException) {
                $this->flash->error('member.flash.last_admin');
            }

            return $done;
        }

        if ($emailForm->isSubmitted() && $emailForm->isValid()) {
            \assert(null !== $emailData->email);
            ($this->changeUserEmail)($member, new Email($emailData->email));
            $this->flash->success('admin.user.flash.email_changed');

            return $done;
        }

        return new Response(
            $this->twig->render('admin/user/edit.html.twig', [
                'member' => $member,
                'role_form' => $roleForm?->createView(),
                'email_form' => $emailForm->createView(),
            ]),
            true === $roleForm?->isSubmitted() || $emailForm->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
