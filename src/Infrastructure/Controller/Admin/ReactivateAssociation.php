<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Admin;

use App\Application\Association\ReactivateAssociation as ReactivateAssociationUseCase;
use App\Domain\Model\Association;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Security\PlatformVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/associations/{id}/reactivate', name: 'admin_association_reactivate', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
#[IsGranted('ROLE_SUPER_ADMIN')]
#[IsGranted(PlatformVoter::MANAGE_ASSOCIATION, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class ReactivateAssociation
{
    public function __construct(
        private Flash $flash,
        private ReactivateAssociationUseCase $reactivateAssociation,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association): Response
    {
        ($this->reactivateAssociation)($association);
        $this->flash->success('admin.association.flash.reactivated');

        return new RedirectResponse($this->urls->generate('admin_association_show', ['id' => (string) $association->id]), Response::HTTP_SEE_OTHER);
    }
}
