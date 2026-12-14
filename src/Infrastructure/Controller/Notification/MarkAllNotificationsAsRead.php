<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Notification;

use App\Application\Notification\MarkAllNotificationsAsRead as MarkAllNotificationsAsReadUseCase;
use App\Domain\Model\Association;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(
    '/{slug}/notifications/tout-lire',
    name: 'notification_mark_all_as_read',
    requirements: ['slug' => Requirement::ASCII_SLUG],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class MarkAllNotificationsAsRead
{
    public function __construct(
        private MarkAllNotificationsAsReadUseCase $markAllNotificationsAsRead,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, Request $request): Response
    {
        ($this->markAllNotificationsAsRead)($association->id);

        $session = $request->getSession();
        \assert($session instanceof FlashBagAwareSessionInterface);
        $session->getFlashBag()->add('success', 'notification.flash.all_read');

        return new RedirectResponse(
            $this->urls->generate('notification_index', ['slug' => $association->slug->value]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
