<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * Adds a flash message, a translation key, to the session of the current request.
 */
final readonly class Flash
{
    public function __construct(private RequestStack $requestStack)
    {
    }

    public function success(string $message): void
    {
        $this->add('success', $message);
    }

    public function error(string $message): void
    {
        $this->add('error', $message);
    }

    private function add(string $type, string $message): void
    {
        $session = $this->requestStack->getSession();
        \assert($session instanceof FlashBagAwareSessionInterface);
        $session->getFlashBag()->add($type, $message);
    }
}
