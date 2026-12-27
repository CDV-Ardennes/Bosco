<?php
declare(strict_types=1);

namespace App\Application\Demo;

use App\Application\Inventory\CloseInventory;
use App\Application\Inventory\RecordInventorySheet;
use App\Application\Notification\NewDefectReportNotification;
use App\Application\UsageGuide\AttachUsageGuide;
use App\Domain\Model\Association;
use App\Domain\Model\AttributeType;
use App\Domain\Model\Category;
use App\Domain\Model\DefectReport;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\Inventory;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Model\Notification;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\Role;
use App\Domain\Model\StorageLocation;
use App\Domain\Model\User;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\Repository\NotificationRepository;
use App\Domain\Repository\StorageLocationRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\ManufacturingYear;
use App\Domain\ValueObject\PerformedOperation;
use App\Domain\ValueObject\Performer;
use App\Domain\ValueObject\Reporter;
use Symfony\Component\Clock\Clock;

/**
 * Creates the association « Ski club de Lanildut » and its data: the demo of Bosco (ADR 0033) and the second
 * association of the fixtures. It uses no Foundry factory, because Foundry is installed in dev and test only.
 *
 * The club has an admin and three members, one category of each processing mode, a closed inventory session of its
 * life jackets, two storage locations with a life jacket that is not with the others, two pending defect reports
 * with the notification of each one (the first one is read), a past maintenance and a planned operation on the
 * minibus, a usage guide on the minibus (ADR 0037), and 1 million tokens for the assistant (ADR 0024). The dates of the maintenance follow the current date,
 * so that the demo always has a past and a planned operation.
 */
final readonly class CreateSkiClub
{
    public const string NAME = 'Ski club de Lanildut';
    public const string ADMIN_EMAIL = 'ski-lanildut@example.com';
    public const string MEMBER_EMAIL = 'membre-ski-lanildut@example.com';

    public function __construct(
        private AssociationRepository $associationRepository,
        private UserRepository $userRepository,
        private CategoryRepository $categoryRepository,
        private EquipmentRepository $equipmentRepository,
        private StorageLocationRepository $storageLocationRepository,
        private InventoryRepository $inventoryRepository,
        private DefectReportRepository $defectReportRepository,
        private NotificationRepository $notificationRepository,
        private MaintenanceRepository $maintenanceRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private SlugGenerator $slugGenerator,
        private RecordInventorySheet $recordSheet,
        private CloseInventory $closeInventory,
        private AttachUsageGuide $attachUsageGuide,
    ) {
    }

    public function __invoke(): Association
    {
        $association = Association::register(self::NAME, $this->slugGenerator);
        $association->changeChatTokenQuota(1);
        $this->associationRepository->save($association);

        $admin = $this->user($association, self::ADMIN_EMAIL, 'Anne', 'Le Bihan', Role::AssociationAdmin);
        $this->user($association, self::MEMBER_EMAIL, 'Yann', 'Kerjean');
        $this->user($association, 'mael.le-goff@example.com', 'Maël', 'Le Goff');
        $this->user($association, 'soizic.tanguy@example.com', 'Soizic', 'Tanguy');

        $plots = $this->category($association, 'Plots d’entraînement', ProcessingMode::Quantity);
        $lifeJackets = $this->category($association, 'Gilets de sauvetage', ProcessingMode::Pooled, 'Gilets numérotés, toutes tailles.', [
            'Taille' => AttributeType::Text,
            'Flottabilité' => AttributeType::Text,
        ]);
        $minibuses = $this->category($association, 'Minibus', ProcessingMode::Individual);

        $shed = new StorageLocation($association, 'Hangar');
        $this->storageLocationRepository->save($shed);
        $minibusTrunk = new StorageLocation($association, 'Coffre du minibus');
        $this->storageLocationRepository->save($minibusTrunk);

        $this->equipmentRepository->save(Equipment::quantity(
            $plots,
            new EquipmentDetails('Plots orange', new \DateTimeImmutable('2022-11-01'), storageLocation: $shed, locationDetail: 'Rack 01'),
            24,
            EquipmentState::InService,
        ));
        $this->equipmentRepository->save(Equipment::quantity(
            $plots,
            new EquipmentDetails('Plots lestés', new \DateTimeImmutable('2022-11-01')),
            12,
            EquipmentState::Planned,
        ));

        $vests = Equipment::pooled($lifeJackets, new EquipmentDetails('Gilets 50 N', new \DateTimeImmutable('2023-10-15'), storageLocation: $shed, locationDetail: 'Portant de gauche', priceAtArrival: 4500));
        $vests->changeAttributeValues([(string) $lifeJackets->attributeByName('Flottabilité')->id => '50 N']);
        $size = (string) $lifeJackets->attributeByName('Taille')->id;
        foreach (['S1' => 'S', 'M1' => 'M', 'M2' => 'M', 'L1' => 'L', 'XL1' => 'XL'] as $label => $unitSize) {
            $vests->addUnit($label, EquipmentState::InService, attributeValues: [$size => $unitSize], storageLocation: 'L1' === $label ? $minibusTrunk : null);
        }
        $this->equipmentRepository->save($vests);
        $this->inventory($vests, $admin, [
            'M2' => [EquipmentState::OutOfService, 'Sangle déchirée.'],
            'XL1' => null,
        ]);

        $minibus = Equipment::individual(
            $minibuses,
            new EquipmentDetails('Minibus 9 places', new \DateTimeImmutable('2019-09-01'), new ManufacturingYear('2019'), priceAtArrival: 2_800_000),
            'AB-123-CD',
            EquipmentState::InService,
        );
        $this->equipmentRepository->save($minibus);
        $this->maintenance($minibus);
        ($this->attachUsageGuide)($association->id, $minibus->id, (string) file_get_contents(__DIR__.'/notice-minibus.pdf'));

        $this->defectReport($vests, $vests->unitByLabel('M1'), 'Boucle cassée', "La boucle de la sangle ventrale ne ferme plus.\nLe gilet est rangé à part, dans le bac du hangar.", new Reporter('Camille', 'Martin', new Email('camille.martin@example.com'), null), read: true);
        $this->defectReport($minibus, null, 'Voyant moteur allumé', 'Le voyant moteur s’est allumé au retour de la sortie.', new Reporter('Lou', 'Bernard', new Email('lou.bernard@example.com'), '06 12 34 56 78'), read: false);

        return $association;
    }

    private function user(Association $association, string $email, string $firstName, string $lastName, Role $role = Role::User): User
    {
        $user = User::forAssociation($association, new Email($email), $firstName, $lastName, $role);
        $this->userRepository->save($user);

        return $user;
    }

    /**
     * @param array<string, AttributeType> $attributes the custom attributes, by name
     */
    private function category(Association $association, string $name, ProcessingMode $processingMode, ?string $description = null, array $attributes = []): Category
    {
        $category = new Category($association, $name, $processingMode, $description);
        $definitions = [];
        foreach ($attributes as $attributeName => $type) {
            $definitions[] = AttributeDefinition::create($attributeName, $type);
        }
        $category->defineAttributes($definitions);
        $this->categoryRepository->save($category);

        return $category;
    }

    /**
     * Records a validated sheet for each unit, then closes the session. A unit is present and in service, unless the
     * results give its state and comment. A unit with a null result has no sheet: the closing marks it missing.
     *
     * @param array<string, array{EquipmentState, string|null}|null> $results unit label => result
     */
    private function inventory(Equipment $equipment, User $user, array $results): void
    {
        $inventory = Inventory::start($equipment, $user);
        $this->inventoryRepository->save($inventory);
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

    private function maintenance(Equipment $minibus): void
    {
        $today = Clock::get()->now()->setTime(0, 0);

        $this->maintenanceRepository->save(Maintenance::record(
            $minibus,
            null,
            $today->modify('-3 months'),
            Performer::named('Garage du Port'),
            'Révision annuelle.',
            [],
            [new PerformedOperation('Vidange moteur', null, 12_000), new PerformedOperation('Pneus hiver', 'Quatre pneus neige.', 48_000)],
        ));
        $this->maintenanceOperationRepository->save(MaintenanceOperation::plan($minibus, null, 'Contrôle technique', $today->modify('+2 months')));
    }

    private function defectReport(Equipment $equipment, ?EquipmentUnit $unit, string $title, string $description, Reporter $reporter, bool $read): void
    {
        $report = DefectReport::submit($equipment, $unit, $title, $description, $reporter);
        $this->defectReportRepository->save($report);

        $notification = Notification::notify(NewDefectReportNotification::fromDefectReport($report));
        if ($read) {
            $notification->markAsRead();
        }
        $this->notificationRepository->save($notification);
    }
}
