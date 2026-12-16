<?php
declare(strict_types=1);

namespace App\Infrastructure\QrCode;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The short host serves the short URLs of equipment and units only (ADR 0029): any other path answers 404. The listener
 * runs before the router (32) and the firewall (8), so the short host never matches another route nor starts a session.
 */
#[AsEventListener(KernelEvents::REQUEST, priority: 64)]
final readonly class RestrictShortHost
{
    public function __construct(
        #[Autowire(env: 'SHORT_URL_HOST')]
        private string $shortUrlHost,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        // The error page of a 404 is a sub-request on the same host.
        if (!$event->isMainRequest() || '' === $this->shortUrlHost || 0 !== strcasecmp($request->getHost(), $this->shortUrlHost)) {
            return;
        }

        if (!preg_match('#^/[EU]/[^/]+$#', $request->getPathInfo())) {
            throw new NotFoundHttpException('The short host serves the short URLs of equipment and units only.');
        }
    }
}
