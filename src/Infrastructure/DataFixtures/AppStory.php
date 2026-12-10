<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures;

use App\Domain\Model\ProcessingMode;
use App\Domain\ValueObject\Email;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Every user has the password "password".
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public const string SUPER_ADMIN_EMAIL = 'admin@bosco.test';

    public function build(): void
    {
        UserFactory::new()->superAdmin()->create([
            'email' => new Email(self::SUPER_ADMIN_EMAIL),
            'firstName' => 'Super',
            'lastName' => 'Admin',
        ]);

        foreach (['Club de voile des Ardennes', 'Union sportive de Sedan'] as $name) {
            $association = AssociationFactory::createOne(['name' => $name]);

            UserFactory::new()->associationAdmin()->create([
                'association' => $association,
                'email' => new Email(\sprintf('admin@%s.test', $association->slug->value)),
            ]);
            UserFactory::createMany(3, ['association' => $association]);

            CategoryFactory::createOne([
                'association' => $association,
                'name' => 'Plots d’entraînement',
                'processingMode' => ProcessingMode::Quantity,
            ]);
            CategoryFactory::createOne([
                'association' => $association,
                'name' => 'Gilets de sauvetage',
                'processingMode' => ProcessingMode::Pooled,
                'description' => 'Gilets numérotés, toutes tailles.',
            ]);
            CategoryFactory::createOne([
                'association' => $association,
                'name' => 'Minibus',
                'processingMode' => ProcessingMode::Individual,
            ]);
        }
    }
}
