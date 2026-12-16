<?php
declare(strict_types=1);

namespace App\Infrastructure\Demo;

use App\Domain\Model\Association;
use App\Domain\ValueObject\Slug;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The association of the public demo (ADR 0033), set by its slug in DEMO_ASSOCIATION. An empty slug turns the demo off.
 */
final readonly class DemoAssociation
{
    public function __construct(
        #[Autowire(env: 'DEMO_ASSOCIATION')]
        private string $slug,
    ) {
    }

    public function isEnabled(): bool
    {
        return '' !== $this->slug;
    }

    /**
     * @throws \LogicException when the demo is off
     */
    public function slug(): Slug
    {
        if (!$this->isEnabled()) {
            throw new \LogicException('The demo is off: DEMO_ASSOCIATION is empty.');
        }

        return new Slug($this->slug);
    }

    public function isDemo(?Association $association): bool
    {
        return $this->isEnabled() && null !== $association && $association->slug->value === $this->slug;
    }
}
