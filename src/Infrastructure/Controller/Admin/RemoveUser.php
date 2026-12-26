<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Admin;

use App\Application\Member\RemoveMember;
use App\Domain\Exception\UserException;
use App\Domain\Model\User;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Security\PlatformVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/utilisateurs/{id}/delete', name: 'admin_user_delete', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
#[IsGranted('ROLE_SUPER_ADMIN')]
#[IsGranted(PlatformVoter::MANAGE_USER, subject: 'member')]
#[IsCsrfTokenValid('submit')]
final readonly class RemoveUser
{
    public function __construct(
        private Flash $flash,
        private RemoveMember $removeMember,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(User $member, #[CurrentUser] User $user): Response
    {
        try {
            ($this->removeMember)($user, $member);
        } catch (UserException) {
            $this->flash->error($member->id->equals($user->id) ? 'admin.user.flash.remove_self' : 'member.flash.last_admin');

            return new RedirectResponse($this->urls->generate('admin_user_edit', ['id' => (string) $member->id]), Response::HTTP_SEE_OTHER);
        }

        $this->flash->success('admin.user.flash.removed');

        return new RedirectResponse($this->urls->generate('admin_user_index'), Response::HTTP_SEE_OTHER);
    }
}
