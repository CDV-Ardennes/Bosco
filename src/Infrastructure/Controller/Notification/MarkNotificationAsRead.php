<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Notification;

use App\Application\Notification\MarkNotificationAsRead as MarkNotificationAsReadUseCase;
use App\Domain\Exception\NotificationException;
use App\Domain\Model\Association;
use App\Domain\ValueObject\Id\NotificationId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Marks one notification as read, then goes back to the page of the list where the admin was.
 */
#[Route(
    '/{slug}/notifications/{id}/lue',
    name: 'notification_mark_as_read',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class MarkNotificationAsRead
{
    public function __construct(
        private MarkNotificationAsReadUseCase $markNotificationAsRead,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, string $id, Request $request, #[MapQueryParameter] int $page = 1): Response
    {
        try {
            ($this->markNotificationAsRead)($association->id, new NotificationId($id));
        } catch (NotificationException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $session = $request->getSession();
        \assert($session instanceof FlashBagAwareSessionInterface);
        $session->getFlashBag()->add('success', 'notification.flash.read');

        return new RedirectResponse(
            $this->urls->generate('notification_index', ['slug' => $association->slug->value] + (1 === $page ? [] : ['page' => $page])),
            Response::HTTP_SEE_OTHER,
        );
    }
}
