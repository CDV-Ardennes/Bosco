<?php
declare(strict_types=1);

namespace App\Infrastructure\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Writes an amount of euro cents in euros, as French does: "1 234,50 €".
 */
final readonly class Euros
{
    private \NumberFormatter $formatter;

    public function __construct()
    {
        $this->formatter = new \NumberFormatter('fr', \NumberFormatter::CURRENCY);
    }

    #[AsTwigFilter('euros')]
    public function format(int $cents): string
    {
        return (string) $this->formatter->formatCurrency($cents / 100, 'EUR');
    }
}
