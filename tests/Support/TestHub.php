<?php
declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Container\ContainerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\TokenFactoryInterface;
use Symfony\Component\Mercure\ProtocolVersion;
use Symfony\Component\Mercure\Update;

/**
 * The Mercure hub of the test environment (ADR 0023): it keeps the published updates instead of sending them, or
 * fails like a hub that is down. The URLs, the cookie and the token factory are those of the real hub, so the cookie
 * of a page is the cookie of production.
 */
final class TestHub implements HubInterface
{
    /** @var list<Update> */
    private array $updates = [];
    private bool $down = false;

    public function __construct(private readonly HubInterface $inner)
    {
    }

    public static function in(ContainerInterface $container): self
    {
        // PHPStan reads the container of the dev environment, which has no test hub.
        $hub = $container->get(self::class); // @phpstan-ignore symfonyContainer.serviceNotFound
        \assert($hub instanceof self);

        return $hub;
    }

    /**
     * @return list<Update>
     */
    public function updates(): array
    {
        return $this->updates;
    }

    public function goDown(): void
    {
        $this->down = true;
    }

    public function publish(Update $update): string
    {
        if ($this->down) {
            throw new \RuntimeException('The hub is down.');
        }
        $this->updates[] = $update;

        return 'urn:uuid:'.\count($this->updates);
    }

    public function getPublicUrl(): string
    {
        return $this->inner->getPublicUrl();
    }

    public function getFactory(): ?TokenFactoryInterface
    {
        return $this->inner->getFactory();
    }

    public function getProtocolVersion(): ProtocolVersion
    {
        return $this->inner->getProtocolVersion();
    }

    public function getCookieName(): string
    {
        return $this->inner->getCookieName();
    }
}
