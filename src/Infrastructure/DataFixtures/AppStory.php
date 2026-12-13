<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures;

use App\Application\Inventory\CloseInventory;
use App\Application\Inventory\RecordInventorySheet;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\ValueObject\Email;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\DefectReportFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\InventoryFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Every user has the password UserFactory::DEFAULT_PASSWORD and an email on example.com. The pooled equipment has a
 * closed inventory session, recorded with the use cases, where one unit was out of service and one was missing. Two
 * defect reports are pending: one on a unit of the pooled equipment, one on the minibus.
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

    public function __construct(
        private readonly RecordInventorySheet $recordSheet,
        private readonly CloseInventory $closeInventory,
    ) {
    }

    public function build(): void
    {
        UserFactory::new()->superAdmin()->create([
            'email' => new Email(self::SUPER_ADMIN_EMAIL),
            'firstName' => 'Super',
            'lastName' => 'Admin',
        ]);

        foreach (self::ASSOCIATIONS as $name => $adminLocalPart) {
            $association = AssociationFactory::createOne(['name' => $name]);

            $admin = UserFactory::new()->associationAdmin()->create([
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
            $vests = EquipmentFactory::createOne([
                'category' => $lifeJackets,
                'name' => 'Gilets 50 N',
                'unitLabels' => ['S1', 'M1', 'M2', 'L1', 'XL1'],
                'purchaseValue' => 4500,
            ]);
            $this->inventory($vests, $admin);
            $minibus = EquipmentFactory::createOne([
                'category' => $minibuses,
                'name' => 'Minibus 9 places',
                'serialNumber' => 'AB-123-CD',
                'manufacturingYear' => '2019',
                'purchaseValue' => 2_800_000,
            ]);

            DefectReportFactory::createOne([
                'equipment' => $vests,
                'unit' => $vests->units()[1],
                'title' => 'Boucle cassée',
                'description' => "La boucle de la sangle ventrale ne ferme plus.\nLe gilet est rangé à part, dans le bac du hangar.",
                'firstName' => 'Camille',
                'lastName' => 'Martin',
                'email' => 'camille.martin@example.com',
            ]);
            DefectReportFactory::createOne([
                'equipment' => $minibus,
                'title' => 'Voyant moteur allumé',
                'description' => 'Le voyant moteur s’est allumé au retour de la régate.',
                'firstName' => 'Lou',
                'lastName' => 'Bernard',
                'email' => 'lou.bernard@example.com',
                'phone' => '06 12 34 56 78',
            ]);
        }
    }

    /**
     * L1, M1 and S1 are present, M2 is out of service, and XL1 has no sheet: the closing marks it missing.
     */
    private function inventory(Equipment $equipment, User $user): void
    {
        $inventory = InventoryFactory::createOne(['equipment' => $equipment, 'startedBy' => $user]);
        $associationId = $equipment->association->id;
        [$l1, $m1, $m2, $s1] = $equipment->units();

        foreach ([[$l1, EquipmentState::InService, null], [$m1, EquipmentState::InService, null], [$m2, EquipmentState::OutOfService, 'Sangle déchirée.'], [$s1, EquipmentState::InService, null]] as [$unit, $state, $comment]) {
            ($this->recordSheet)($associationId, $inventory->id, $unit->id, null, $state, $comment, null, true, $user);
        }
        ($this->closeInventory)($associationId, $inventory->id, $user);
    }
}
