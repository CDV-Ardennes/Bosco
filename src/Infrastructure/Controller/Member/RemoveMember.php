<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Member;

use App\Application\Member\RemoveMember as RemoveMemberUseCase;
use App\Domain\Exception\UserException;
use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Security\MemberVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(
    '/{slug}/membres/{id}/delete',
    name: 'member_delete',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(MemberVoter::MANAGE, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class RemoveMember
{
    public function __construct(
        private Flash $flash,
        private RemoveMemberUseCase $removeMember,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, User $member, #[CurrentUser] User $user): Response
    {
        try {
            ($this->removeMember)($association->id, $user->id, $member->id);
        } catch (UserException) {
            $this->flash->error($member->id->equals($user->id) ? 'member.flash.remove_self' : 'member.flash.last_admin');

            return new RedirectResponse(
                $this->urls->generate('member_edit', ['slug' => $association->slug->value, 'id' => (string) $member->id]),
                Response::HTTP_SEE_OTHER,
            );
        }

        $this->flash->success('member.flash.removed');

        return new RedirectResponse(
            $this->urls->generate('member_index', ['slug' => $association->slug->value]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
