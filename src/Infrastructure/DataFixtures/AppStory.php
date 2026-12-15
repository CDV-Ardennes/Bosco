<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures;

use App\Application\Inventory\ApplyEquipmentUnitTransition;
use App\Application\Inventory\CloseInventory;
use App\Application\Inventory\RecordInventorySheet;
use App\Application\Notification\NewDefectReportNotification;
use App\Domain\Model\Association;
use App\Domain\Model\AttributeType;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\ValueObject\Email;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\DefectReportFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\InventoryFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceOperationFactory;
use App\Infrastructure\DataFixtures\Factory\NotificationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Every user has the password UserFactory::DEFAULT_PASSWORD and an email on example.com.
 *
 * The sailing club has its real fleet and its real life jackets. Each life jacket equipment has a closed inventory
 * session, recorded with the use cases, that gives the results of the inventory sheet of the club. The ski club has a
 * small catalog with one category of each processing mode, and a closed inventory session of its pooled equipment.
 * Each association has two pending defect reports: one on a unit of a pooled equipment, one on an individual
 * equipment. The admins have a notification of each report: the first one is read. Some boats of the sailing club
 * have a price at arrival and a yearly decrease, for the valuation screen. The motor boats of the sailing club have the
 * maintenance history and the planned operations of the maintenance spreadsheet of the club (ADR 0026).
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public const string SUPER_ADMIN_EMAIL = 'admin@example.com';

    /**
     * The life jackets of the inventory sheet of the sailing club, updated on 17/10/2026, grouped by brand, size and
     * year of entry: brand, size, year of entry, colour, colour of the shoulder strap, buoyancy, unit labels.
     */
    private const array LIFE_JACKETS = [
        ['Houat nature', 'XS', 2017, 'Bleu', 'jaune', '40 N', ['XS%d', 1, 9, []]],
        ['Aqua Vet', 'L', 2008, 'Jaune', 'bleue', '70 N', ['LM%d', 1, 16, [11]]],
        ['Aqua Vet', 'XL', 2008, 'Jaune', 'mauve', '70 N', ['XL%d', 1, 16, [3, 11]]],
        ['Tribord BA50N', 'M', 2022, 'Bleu', 'verte', '50 N (40-60 kg)', ['M%03d', 1, 16, []]],
        ['Tribord BA50N', 'L', 2022, 'Bleu', 'bleue', '50 N (60-80 kg)', ['L%03d', 1, 10, []]],
        ['Tribord BA50N', 'XL', 2022, 'Bleu', 'mauve', '50 N (80-100 kg)', ['XL%03d', 1, 10, []]],
        ['Tribord BA50N', 'XXL', 2024, 'Bleu', 'rouge', '50 N (plus de 100 kg)', ['XXL%03d', 1, 7, []]],
    ];

    /**
     * The inventory results of the life jackets that differ from "in service, with no comment". A missing life jacket
     * has no sheet, and the closing of the session marks it missing.
     */
    private const array LIFE_JACKET_RESULTS = [
        'M005' => [EquipmentState::OutOfService, 'Boucle sous-cutale : clips HS.'],
        'M007' => [EquipmentState::InService, 'Boucle sous-cutale à recoudre, à surveiller.'],
        'M011' => [EquipmentState::InService, 'Emprunté par Thomas à l’automne 2025.'],
        'XL001' => [EquipmentState::InService, 'Emprunté par Thomas à l’automne 2025.'],
        'XL004' => null,
        'XL009' => null,
    ];

    public function __construct(
        private readonly RecordInventorySheet $recordSheet,
        private readonly CloseInventory $closeInventory,
        private readonly ApplyEquipmentUnitTransition $applyUnitTransition,
    ) {
    }

    public function build(): void
    {
        UserFactory::new()->superAdmin()->create([
            'email' => new Email(self::SUPER_ADMIN_EMAIL),
            'firstName' => 'Super',
            'lastName' => 'Admin',
        ]);

        $this->sailingClub($this->association('Club de Voile des Vieilles-Forges de Charleville-Mézières', 'cvvfcm', chatTokenQuota: 1));
        $this->skiClub($this->association('Ski club de Lanildut', 'ski-lanildut'));
    }

    /**
     * Creates the association, its admin and three members. One member has a known email, membre-<admin>@example.com,
     * for the end-to-end tests (ADR 0023). The sailing club has 1 million tokens for the chatbot (ADR 0024).
     *
     * @return array{Association, User}
     */
    private function association(string $name, string $adminLocalPart, int $chatTokenQuota = 0): array
    {
        $association = AssociationFactory::createOne(['name' => $name, 'chatTokenQuota' => $chatTokenQuota]);
        $admin = UserFactory::new()->associationAdmin()->create([
            'association' => $association,
            'email' => new Email($adminLocalPart.'@example.com'),
        ]);
        UserFactory::createOne(['association' => $association, 'email' => new Email('membre-'.$adminLocalPart.'@example.com')]);
        UserFactory::createMany(2, ['association' => $association]);

        return [$association, $admin];
    }

    /**
     * @param array{Association, User} $association
     */
    private function sailingClub(array $association): void
    {
        [$association, $admin] = $association;

        $motorBoats = CategoryFactory::createOne([
            'association' => $association,
            'name' => 'Bateaux moteur',
            'processingMode' => ProcessingMode::Individual,
            'description' => 'Bateaux de sécurité et d’encadrement.',
            'attributes' => [
                'Marque' => AttributeType::Text,
                'Modèle' => AttributeType::Text,
                'N° de série moteur' => AttributeType::Text,
                'Puissance (CV)' => AttributeType::Number,
                'Filtre à huile' => AttributeType::Text,
                'Filtre à essence' => AttributeType::Text,
                'Bougies' => AttributeType::Text,
                'Kit entretien' => AttributeType::Text,
            ],
        ]);
        $motorBoatDecrease = ['yearlyDecrease' => '12'];
        // The engine cards of the maintenance spreadsheet of the club.
        $mercury25 = ['Marque' => 'Mercury', 'Modèle' => '25CV EFI', 'Puissance (CV)' => 25, 'Filtre à huile' => '8M0162831', 'Filtre à essence' => '8M0088825', 'Bougies' => 'DCPR6E', 'Kit entretien' => '8M0120839'];
        $newmatic = $this->boat($motorBoats, 'Newmatic 360 25 CV', 2024, attributes: $motorBoatDecrease + [
            'priceAtArrival' => 650_000,
            'attributeValues' => ['N° de série moteur' => '1R029555'] + $mercury25,
        ]);
        $newmatic15 = $this->boat($motorBoats, 'Newmatic 360 15 CV', 2021, attributes: $motorBoatDecrease + [
            'attributeValues' => ['Marque' => 'Mercury', 'Modèle' => '15CV EFI', 'N° de série moteur' => '1R044748', 'Puissance (CV)' => 15, 'Filtre à huile' => '8M0162831', 'Filtre à essence' => '8537331', 'Bougies' => 'DCPR6E', 'Kit entretien' => '8M0151469'],
        ]);
        $this->boat($motorBoats, 'Abeille Forges', 2024, 'Moteur électrique de 1 kW.', attributes: $motorBoatDecrease + ['priceAtArrival' => 200_000]);
        $semi = $this->boat($motorBoats, 'Le semi', 2018, 'Moteur de 25 CV.', attributes: $motorBoatDecrease + ['attributeValues' => $mercury25]);
        $this->motorBoatMaintenance($newmatic15, $newmatic, $semi);

        $cruisers = CategoryFactory::createOne([
            'association' => $association,
            'name' => 'Habitables',
            'processingMode' => ProcessingMode::Individual,
        ]);
        $this->boat($cruisers, 'Sprinto Club', 2009);

        $catamarans = CategoryFactory::createOne([
            'association' => $association,
            'name' => 'Catamarans',
            'processingMode' => ProcessingMode::Pooled,
            'description' => 'Catamarans numérotés sur la coque.',
        ]);
        $this->boat($catamarans, 'Erplast M CDV', 2021, unitLabels: ['M4', 'M5', 'M6']);
        $this->boat($catamarans, 'Erplast M Club', 2025, unitLabels: ['M7', 'M8', 'M9']);

        $dinghies = CategoryFactory::createOne([
            'association' => $association,
            'name' => 'Dériveurs',
            'processingMode' => ProcessingMode::Pooled,
            'description' => 'Dériveurs identifiés par leur numéro de voile.',
            'attributes' => ['Taille de voile' => AttributeType::Text],
        ]);
        // The labels are the sail numbers, the same as the hull numbers.
        $lasers = EquipmentFactory::createOne([
            'category' => $dinghies,
            'name' => 'Lasers XD régate',
            'unitLabels' => ['207653', '207665', '207666', '207696'],
            'attributeValues' => ['Taille de voile' => 'Radial'],
            'unitAttributeValues' => ['207653' => ['Taille de voile' => 'Standard']],
            'inventoryEntryDate' => new \DateTimeImmutable('2015-02-15'),
            'priceAtArrival' => 750_000,
            'yearlyDecrease' => '8',
            'estimatedReplacementPrice' => 1_050_000,
        ]);
        $this->putOutOfService($lasers, '207653', 'Mât fissuré au niveau du vit-de-mulet.');
        $declics = EquipmentFactory::createOne([
            'category' => $dinghies,
            'name' => 'Declics',
            'unitLabels' => ['1', '2'],
        ]);
        $this->putOutOfService($declics, '2', 'Coque percée à l’étrave.');

        $lifeJackets = CategoryFactory::createOne([
            'association' => $association,
            'name' => 'Gilets',
            'processingMode' => ProcessingMode::Pooled,
            'description' => 'Gilets de sauvetage, regroupés par marque, taille et année d’entrée. L’épaulette porte la couleur de la taille.',
        ]);
        foreach (self::LIFE_JACKETS as [$brand, $size, $year, $colour, $strapColour, $buoyancy, [$labelFormat, $first, $last, $gaps]]) {
            $labels = array_map(
                static fn (int $number): string => \sprintf($labelFormat, $number),
                array_values(array_diff(range($first, $last), $gaps)),
            );
            $vests = EquipmentFactory::createOne([
                'category' => $lifeJackets,
                'name' => \sprintf('Gilets %s %s (%d)', $brand, $size, $year),
                'inventoryEntryDate' => new \DateTimeImmutable($year.'-01-01'),
                'notes' => \sprintf('%s, épaulette %s. Flottabilité %s.', $colour, $strapColour, $buoyancy),
                'unitLabels' => $labels,
            ]);
            $this->inventory($vests, $admin, self::LIFE_JACKET_RESULTS);

            if ('Tribord BA50N' === $brand && 'M' === $size) {
                $buckle = DefectReportFactory::createOne([
                    'equipment' => $vests,
                    'unit' => $this->unit($vests, 'M007'),
                    'title' => 'Boucle sous-cutale décousue',
                    'description' => "La couture de la boucle sous-cutale a lâché d’un côté.\nLe gilet est rangé à part, dans le bac du hangar.",
                    'firstName' => 'Camille',
                    'lastName' => 'Martin',
                    'email' => 'camille.martin@example.com',
                ]);
                NotificationFactory::new()->read()->create(['payload' => NewDefectReportNotification::fromDefectReport($buckle)]);
            }
        }

        $kitchen = CategoryFactory::createOne([
            'association' => $association,
            'name' => 'Cuisine / Bar',
            'processingMode' => ProcessingMode::Quantity,
        ]);
        EquipmentFactory::createOne([
            'category' => $kitchen,
            'name' => 'Eco cup CVVFCM',
            'inventoryEntryDate' => new \DateTimeImmutable('2023-01-01'),
            'quantity' => 200,
        ]);

        $engine = DefectReportFactory::createOne([
            'equipment' => $newmatic,
            'title' => 'Le moteur cale au ralenti',
            'description' => 'Le moteur a calé trois fois au ralenti pendant la sécurité de la régate.',
            'firstName' => 'Lou',
            'lastName' => 'Bernard',
            'email' => 'lou.bernard@example.com',
            'phone' => '06 12 34 56 78',
        ]);
        NotificationFactory::createOne(['payload' => NewDefectReportNotification::fromDefectReport($engine)]);
    }

    /**
     * @param array{Association, User} $association
     */
    private function skiClub(array $association): void
    {
        [$association, $admin] = $association;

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
            'priceAtArrival' => 4500,
        ]);
        $this->inventory($vests, $admin, [
            'M2' => [EquipmentState::OutOfService, 'Sangle déchirée.'],
            'XL1' => null,
        ]);
        $minibus = EquipmentFactory::createOne([
            'category' => $minibuses,
            'name' => 'Minibus 9 places',
            'serialNumber' => 'AB-123-CD',
            'manufacturingYear' => '2019',
            'priceAtArrival' => 2_800_000,
        ]);

        $buckle = DefectReportFactory::createOne([
            'equipment' => $vests,
            'unit' => $this->unit($vests, 'M1'),
            'title' => 'Boucle cassée',
            'description' => "La boucle de la sangle ventrale ne ferme plus.\nLe gilet est rangé à part, dans le bac du hangar.",
            'firstName' => 'Camille',
            'lastName' => 'Martin',
            'email' => 'camille.martin@example.com',
        ]);
        NotificationFactory::new()->read()->create(['payload' => NewDefectReportNotification::fromDefectReport($buckle)]);
        $engine = DefectReportFactory::createOne([
            'equipment' => $minibus,
            'title' => 'Voyant moteur allumé',
            'description' => 'Le voyant moteur s’est allumé au retour de la régate.',
            'firstName' => 'Lou',
            'lastName' => 'Bernard',
            'email' => 'lou.bernard@example.com',
            'phone' => '06 12 34 56 78',
        ]);
        NotificationFactory::createOne(['payload' => NewDefectReportNotification::fromDefectReport($engine)]);
    }

    /**
     * The maintenance spreadsheet of the motor boats of the sailing club: the done history of each boat, by the typed
     * performer "Yohan", and the planned operations. The seasons of the sheet get exact dates, so the operations of
     * 2026 are overdue.
     */
    private function motorBoatMaintenance(Equipment $newmatic15, Equipment $newmatic25, Equipment $semi): void
    {
        $seasonStart = new \DateTimeImmutable('2026-04-01');
        $season = new \DateTimeImmutable('2026-07-01');
        $winter = new \DateTimeImmutable('2027-01-15');
        $planned = [
            [$newmatic15, 'Graissage direction', $seasonStart],
            [$newmatic25, 'Graissage direction', $seasonStart],
            [$semi, 'Graissage direction', $seasonStart],
            [$semi, 'Gonflage et recherche de fuites', $seasonStart],
            [$newmatic15, 'Réparation filoirs ligne de vie', $season],
            [$newmatic15, 'Renforcement rouleaux remorque', $season],
            [$newmatic15, 'Vidange + Filtre', $winter],
            [$newmatic25, 'Vidange + Filtre', $winter],
            [$semi, 'Vidange + Filtre', $winter],
            [$newmatic15, 'Pompe à eau', $winter],
            [$semi, 'Pompe à eau', $winter],
            [$newmatic15, 'Bougies', $winter],
            [$newmatic25, 'Bougies', $winter],
            [$semi, 'Bougies', $winter],
            [$newmatic15, 'Vidange embase', $winter],
            [$newmatic25, 'Vidange embase', $winter],
            [$semi, 'Vidange embase', $winter],
        ];
        foreach ($planned as [$boat, $name, $date]) {
            MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => $name, 'date' => $date]);
        }

        $done = [
            [$newmatic15, '2025-07-26', [
                ['Bougies', 'Vidange à faire', 1600],
                ['Graissage direction', null, 0],
                ['Filtre à essence', 'Nettoyage sans remplacement', 0],
            ]],
            [$newmatic15, '2026-01-17', [
                ['Vidange moteur', null, 2800],
                ['Vidange embase', null, 1594],
                ['Filtre à essence', 'Kit entretien 100h', 3630],
                ['Filtre à huile', 'Kit entretien 100h', 0],
            ]],
            [$newmatic25, '2026-01-17', [['Vidange moteur', null, 2800]]],
            [$newmatic25, '2026-02-14', [['Filtre à huile', null, 1311]]],
            [$semi, '2026-01-17', [
                ['Bougies', null, 2678],
                ['Vidange moteur', null, 2800],
                ['Vidange embase', null, 1594],
            ]],
            [$semi, '2026-02-14', [['Filtre à Huile', null, 1311]]],
        ];
        foreach ($done as [$boat, $date, $operations]) {
            MaintenanceFactory::createOne([
                'equipment' => $boat,
                'date' => new \DateTimeImmutable($date),
                'performerName' => 'Yohan',
                'operations' => $operations,
            ]);
        }
    }

    /**
     * Creates a boat that entered the inventory in the year when it was made. A boat of a pooled category gets the
     * unit labels. The attributes add the prices of the boat.
     *
     * @param list<string>         $unitLabels
     * @param array<string, mixed> $attributes
     */
    private function boat(Category $category, string $name, int $year, ?string $notes = null, array $unitLabels = [], array $attributes = []): Equipment
    {
        return EquipmentFactory::createOne($attributes + [
            'category' => $category,
            'name' => $name,
            'manufacturingYear' => (string) $year,
            'inventoryEntryDate' => new \DateTimeImmutable($year.'-01-01'),
            'notes' => $notes,
            'unitLabels' => $unitLabels,
        ]);
    }

    private function putOutOfService(Equipment $equipment, string $label, string $statusComment): void
    {
        ($this->applyUnitTransition)($equipment->association->id, $equipment->id, $this->unit($equipment, $label)->id, EquipmentState::PUT_OUT_OF_SERVICE, $statusComment);
    }

    private function unit(Equipment $equipment, string $label): EquipmentUnit
    {
        foreach ($equipment->units() as $unit) {
            if ($label === $unit->label) {
                return $unit;
            }
        }

        throw new \LogicException(\sprintf('The equipment "%s" has no unit "%s".', $equipment->name, $label));
    }

    /**
     * Records a validated sheet for each unit, then closes the session. A unit is present and in service, unless the
     * results give its state and comment. A unit with a null result has no sheet: the closing marks it missing.
     *
     * @param array<string, array{EquipmentState, string|null}|null> $results unit label => result
     */
    private function inventory(Equipment $equipment, User $user, array $results): void
    {
        $inventory = InventoryFactory::createOne(['equipment' => $equipment, 'startedBy' => $user]);
        $associationId = $equipment->association->id;

        foreach ($equipment->units() as $unit) {
            $result = \array_key_exists($unit->label, $results) ? $results[$unit->label] : [EquipmentState::InService, null];
            if (null === $result) {
                continue;
            }

            [$state, $comment] = $result;
            ($this->recordSheet)($associationId, $inventory->id, $unit->id, null, $state, $comment, null, true, $user);
        }
        ($this->closeInventory)($associationId, $inventory->id, $user);
    }
}
