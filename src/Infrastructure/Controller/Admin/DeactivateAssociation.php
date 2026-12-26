<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Admin;

use App\Application\Association\DeactivateAssociation as DeactivateAssociationUseCase;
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

#[Route('/admin/associations/{id}/deactivate', name: 'admin_association_deactivate', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
#[IsGranted('ROLE_SUPER_ADMIN')]
#[IsGranted(PlatformVoter::MANAGE_ASSOCIATION, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class DeactivateAssociation
{
    public function __construct(
        private Flash $flash,
        private DeactivateAssociationUseCase $deactivateAssociation,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association): Response
    {
        ($this->deactivateAssociation)($association);
        $this->flash->success('admin.association.flash.deactivated');

        return new RedirectResponse($this->urls->generate('admin_association_show', ['id' => (string) $association->id]), Response::HTTP_SEE_OTHER);
    }
}
