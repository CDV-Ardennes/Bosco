<?php
declare(strict_types=1);

namespace App\Infrastructure\Twig;

use App\Domain\Model\Association;
use App\Infrastructure\Demo\DemoAssociation;
use Twig\Attribute\AsTwigFunction;

/**
 * The button « Essayer la démo » and the banner of the demo (ADR 0032).
 */
final readonly class Demo
{
    public function __construct(private DemoAssociation $demoAssociation)
    {
    }

    #[AsTwigFunction('demo_enabled')]
    public function enabled(): bool
    {
        return $this->demoAssociation->isEnabled();
    }

    #[AsTwigFunction('is_demo')]
    public function isDemo(?Association $association): bool
    {
        return $this->demoAssociation->isDemo($association);
    }
}
