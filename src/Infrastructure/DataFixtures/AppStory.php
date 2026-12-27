<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures;

use App\Application\Demo\CreateSkiClub;
use App\Application\Inventory\ApplyEquipmentTransition;
use App\Application\Inventory\CloseInventory;
use App\Application\Inventory\RecordInventorySheet;
use App\Application\Notification\NewDefectReportNotification;
use App\Domain\Model\Association;
use App\Domain\Model\AttributeType;
use App\Domain\Model\Category;
use App\Domain\Model\ChatUsage;
use App\Domain\Model\Conversation;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\ChatUsageRepository;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Email;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\DefectReportFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\InventoryFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceOperationFactory;
use App\Infrastructure\DataFixtures\Factory\NotificationFactory;
use App\Infrastructure\DataFixtures\Factory\StorageLocationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Zenstruck\Foundry\Story;

/**
 * Every user has an email on example.com.
 *
 * The sailing club has its real fleet and its real life jackets. Each life jacket equipment has a closed inventory
 * session, recorded with the use cases, that gives the results of the inventory sheet of the club. The sailing club has
 * two pending defect reports: one on a unit of a pooled equipment, one on an individual equipment. The admins have a
 * notification of each report: the first one is read. Some boats of the sailing club have a price at arrival and a
 * yearly decrease, for the valuation screen. The sailing club has storage locations, and the units of its catamarans and
 * of its lasers are in two of them. The motor boats of the sailing club have the maintenance history and the
 * planned operations of the maintenance spreadsheet of the club (ADR 0026). The admin of the sailing club has two
 * conversations with the assistant, for the screenshots of the features page.
 *
 * The ski club is the demo of Bosco: CreateSkiClub builds it, here and in production (ADR 0033).
 */
final class AppStory extends Story
{
    /** The reporters of the defect reports. */
    private const array CAMILLE = ['firstName' => 'Camille', 'lastName' => 'Martin', 'email' => 'camille.martin@example.com'];
    private const array LOU = ['firstName' => 'Lou', 'lastName' => 'Bernard', 'email' => 'lou.bernard@example.com', 'phone' => '06 12 34 56 78'];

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
        private readonly ApplyEquipmentTransition $applyTransition,
        private readonly CreateSkiClub $createSkiClub,
        private readonly ConversationRepository $conversationRepository,
        private readonly ChatUsageRepository $chatUsageRepository,
    ) {
    }

    public function build(): void
    {
        UserFactory::new()->superAdmin()->create([
            'email' => new Email(self::SUPER_ADMIN_EMAIL),
            'firstName' => 'Super',
            'lastName' => 'Admin',
        ]);

        [, $sailingClubAdmin] = $sailingClub = $this->association('Club de Voile des Vieilles-Forges de Charleville-Mézières', 'cvvfcm', chatTokenQuota: 1);
        $this->sailingClub($sailingClub);
        $this->conversation($sailingClubAdmin);

        ($this->createSkiClub)();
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
        // The admin has a fixed name: the screenshots of the features page greet them (ADR 0033).
        $admin = UserFactory::new()->associationAdmin()->create([
            'association' => $association,
            'email' => new Email($adminLocalPart.'@example.com'),
            'firstName' => 'Marion',
            'lastName' => 'Lefèvre',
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

        $shed = StorageLocationFactory::createOne(['association' => $association, 'name' => 'Hangar']);
        $sailLoft = StorageLocationFactory::createOne(['association' => $association, 'name' => 'Voilerie']);
        $trailer = StorageLocationFactory::createOne(['association' => $association, 'name' => 'Remorque']);
        $clubhouse = StorageLocationFactory::createOne(['association' => $association, 'name' => 'Club-house']);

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
            'storageLocation' => $shed,
            'locationDetail' => 'Travée 2',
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
        $this->boat($catamarans, 'Erplast M CDV', 2021, unitLabels: ['M4', 'M5', 'M6'], attributes: ['storageLocation' => $shed, 'unitLocations' => ['M6' => $trailer]]);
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
            'storageLocation' => $shed,
            'locationDetail' => 'Rack 01',
            'unitLocations' => ['207653' => $sailLoft],
            'unitLocationDetails' => ['207653' => 'Table de réparation', '207696' => 'Rack 02'],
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
                'storageLocation' => $sailLoft,
                'locationDetail' => 'Portant '.$size,
            ]);
            $this->inventory($vests, $admin, self::LIFE_JACKET_RESULTS);

            if ('Tribord BA50N' === $brand && 'M' === $size) {
                self::defectReport(self::CAMILLE, [
                    'equipment' => $vests,
                    'unit' => $vests->unitByLabel('M007'),
                    'title' => 'Boucle sous-cutale décousue',
                    'description' => "La couture de la boucle sous-cutale a lâché d’un côté.\nLe gilet est rangé à part, dans le bac du hangar.",
                ], read: true);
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
            'storageLocation' => $clubhouse,
            'inventoryEntryDate' => new \DateTimeImmutable('2023-01-01'),
            'quantity' => 200,
        ]);

        self::defectReport(self::LOU, [
            'equipment' => $newmatic,
            'title' => 'Le moteur cale au ralenti',
            'description' => 'Le moteur a calé trois fois au ralenti pendant la sécurité de la régate.',
        ], read: false);
    }

    /**
     * Two conversations of the admin with the assistant (ADR 0024), with the tokens that the answers used: a question and
     * its answer, and the import of a CSV file that waits for the confirmation of the admin.
     */
    private function conversation(User $admin): void
    {
        $conversation = Conversation::start($admin);
        $conversation->ask('Quels gilets sont hors service ou manquants ?');
        $conversation->addAnswer(
            "Trois gilets ne sont pas disponibles :\n\n"
            ."- **M005** (Gilets Tribord BA50N M) : hors service, boucle sous-cutale, clips HS.\n"
            ."- **XL004** (Gilets Aqua Vet XL) : manquant à l’inventaire.\n"
            ."- **XL009** (Gilets Aqua Vet XL) : manquant à l’inventaire.\n\n"
            .'Le gilet M007 est en service, mais sa boucle sous-cutale est à recoudre.',
            inputTokens: 5200,
            outputTokens: 180,
        );
        $conversation->endTurn();
        $this->conversationRepository->save($conversation);
        $this->chatUsageRepository->save(ChatUsage::record($conversation, 'mistral-large-latest', 5200, 180));

        // The import of a CSV file (ADR 0024), which waits for the confirmation of the admin.
        $import = Conversation::start($admin);
        $import->ask('Importe les dériveurs de ce fichier.', fileName: 'deriveurs-2027.csv');
        $rows = [[
            'categoryId' => (string) CategoryFactory::find(['name' => 'Dériveurs'])->id,
            'name' => 'Optimist club',
            'inventoryEntryDate' => '2027-01-15',
            'units' => [
                ['label' => 'OPT1', 'attributes' => ['Taille de voile' => 'Standard']],
                ['label' => 'OPT2', 'attributes' => ['Taille de voile' => 'Standard']],
                ['label' => 'OPT3', 'state' => 'out_of_service', 'statusComment' => 'Dérive fendue.'],
            ],
        ]];
        $call = ['id' => 'import-1', 'name' => 'bosco_import_equipment', 'arguments' => ['rows' => $rows]];
        $import->addAnswer('Le fichier contient un matériel de la catégorie Dériveurs, avec trois unités. Je l’importe ?', [$call], 4100, 260);
        $import->addToolResult('import-1', 'bosco_import_equipment', ['rows' => $rows], '', pending: true);
        $import->endTurn();
        $this->conversationRepository->save($import);
        $this->chatUsageRepository->save(ChatUsage::record($import, 'mistral-large-latest', 4100, 260));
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
        ($this->applyTransition)($equipment->association->id, $equipment->id, $equipment->unitByLabel($label)->id, EquipmentState::PUT_OUT_OF_SERVICE, $statusComment);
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

    /**
     * Submits a defect report, with the notification of the admins.
     *
     * @param array<string, string> $reporter
     * @param array<string, mixed>  $report
     */
    private static function defectReport(array $reporter, array $report, bool $read): void
    {
        $defectReport = DefectReportFactory::createOne($report + $reporter);
        ($read ? NotificationFactory::new()->read() : NotificationFactory::new())->create(['payload' => NewDefectReportNotification::fromDefectReport($defectReport)]);
    }
}
