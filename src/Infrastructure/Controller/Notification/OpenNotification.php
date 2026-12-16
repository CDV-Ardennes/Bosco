<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Notification;

use App\Application\Notification\MarkNotificationAsRead;
use App\Domain\Exception\NotificationException;
use App\Domain\Model\Association;
use App\Domain\ValueObject\Id\NotificationId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Marks the notification as read, then shows the page that it is about (ADR 0020). The route is a GET, so that the
 * link works in a new tab and from the email. It has no CSRF token: marking as read is idempotent and changes no
 * equipment.
 */
#[Route(
    '/{slug}/notifications/{id}',
    name: 'notification_open',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class OpenNotification
{
    public function __construct(
        private MarkNotificationAsRead $markNotificationAsRead,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, string $id): Response
    {
        try {
            $notification = ($this->markNotificationAsRead)($association->id, new NotificationId($id));
        } catch (NotificationException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        return new RedirectResponse(
            $this->urls->generate($notification->actionRoute, ['slug' => $association->slug->value] + $notification->actionParams),
            Response::HTTP_SEE_OTHER,
        );
    }
}
