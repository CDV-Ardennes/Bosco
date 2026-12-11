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
 * Every user has the password UserFactory::DEFAULT_PASSWORD and an email on example.com.
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public const string SUPER_ADMIN_EMAIL = 'admin@example.com';

    /** Association name => local part of the email of its admin. */
    private const array ASSOCIATIONS = [
        'Club de Voile des Vieilles-Forges de Charleville-Mézières' => 'cvvfcm',
        'Ski club de Lanildut' => 'ski-lanildut',
    ];

    public function build(): void
    {
        UserFactory::new()->superAdmin()->create([
            'email' => new Email(self::SUPER_ADMIN_EMAIL),
            'firstName' => 'Super',
            'lastName' => 'Admin',
        ]);

        foreach (self::ASSOCIATIONS as $name => $adminLocalPart) {
            $association = AssociationFactory::createOne(['name' => $name]);

            UserFactory::new()->associationAdmin()->create([
                'association' => $association,
                'email' => new Email($adminLocalPart.'@example.com'),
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
