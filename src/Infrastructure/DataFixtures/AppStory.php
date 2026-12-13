<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures;

use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\ValueObject\Email;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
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

            $plots = CategoryFactory::createOne([
                'association' => $association,
                'name' => 'Plots d’entraînement',
                'processingMode' => ProcessingMode::Quantity,
            ]);
            $lifeJackets = CategoryFactory::createOne([
                'association' => $association,
                'name' => 'Gilets de sauvetage',
                'processingMode' => ProcessingMode::Pooled,
                'description' => 'Gilets numérotés, toutes tailles.',
            ]);
            $minibuses = CategoryFactory::createOne([
                'association' => $association,
                'name' => 'Minibus',
                'processingMode' => ProcessingMode::Individual,
            ]);

            EquipmentFactory::createOne([
                'category' => $plots,
                'name' => 'Plots orange',
                'quantity' => 24,
                'location' => 'Hangar',
            ]);
            EquipmentFactory::createOne([
                'category' => $plots,
                'name' => 'Plots lestés',
                'quantity' => 12,
                'state' => EquipmentState::Planned,
            ]);
            EquipmentFactory::createOne([
                'category' => $lifeJackets,
                'name' => 'Gilets 50 N',
                'unitLabels' => ['S1', 'M1', 'M2', 'L1', 'XL1'],
                'purchaseValue' => 4500,
            ]);
            EquipmentFactory::createOne([
                'category' => $minibuses,
                'name' => 'Minibus 9 places',
                'serialNumber' => 'AB-123-CD',
                'manufacturingYear' => '2019',
                'purchaseValue' => 2_800_000,
            ]);
        }
    }
}
