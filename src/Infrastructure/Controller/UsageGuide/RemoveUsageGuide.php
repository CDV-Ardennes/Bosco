<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\UsageGuide;

use App\Application\UsageGuide\RemoveUsageGuide as RemoveUsageGuideUseCase;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Security\UsageGuideVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(
    '/{slug}/materiel/{id}/notice/supprimer',
    name: 'usage_guide_remove',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(UsageGuideVoter::MANAGE, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class RemoveUsageGuide
{
    public function __construct(
        private RemoveUsageGuideUseCase $removeUsageGuide,
        private Flash $flash,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, Equipment $equipment): Response
    {
        ($this->removeUsageGuide)($association->id, $equipment->id);

        $this->flash->success('usage_guide.flash.removed');

        return new RedirectResponse(
            $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => (string) $equipment->id]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
