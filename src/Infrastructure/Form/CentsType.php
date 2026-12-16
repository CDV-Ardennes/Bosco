<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * An amount in euros, stored as an integer of euro cents.
 *
 * @extends AbstractType<int>
 */
final class CentsType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'divisor' => 100,
            'input' => 'integer',
            // The label says the currency: the symbol of the widget would sit under the input.
            'currency' => false,
        ]);
    }

    public function getParent(): string
    {
        return MoneyType::class;
    }
}
