<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\DataFixtures;

use App\Domain\Model\Role;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;
use App\Infrastructure\DataFixtures\AppStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AppStoryTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItLoadsASuperAdminWhoCanLogIn(): void
    {
        AppStory::load();

        $admin = self::getContainer()->get(UserRepository::class)->findByEmail(new Email(AppStory::SUPER_ADMIN_EMAIL));

        self::assertNotNull($admin);
        self::assertSame(Role::SuperAdmin, $admin->role);
        self::assertNull($admin->association);
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($admin, '!ChangeMe!'));
    }

    public function testItLoadsAssociationsWithTheirMembers(): void
    {
        AppStory::load();
        $connection = $this->em->getConnection();

        self::assertSame(
            ['Club de Voile des Vieilles-Forges de Charleville-Mézières', 'Ski club de Lanildut'],
            $connection->fetchFirstColumn('SELECT name FROM association ORDER BY name'),
        );
        self::assertSame(
            [['role' => 'ROLE_ASSOCIATION_ADMIN', 'count' => 2], ['role' => 'ROLE_USER', 'count' => 6]],
            $connection->fetchAllAssociative('SELECT role, COUNT(*) AS count FROM app_user WHERE association_id IS NOT NULL GROUP BY role ORDER BY role'),
        );
    }

    public function testBothClubsHaveChatbotTokens(): void
    {
        AppStory::load();

        self::assertSame(
            [['name' => 'Club de Voile des Vieilles-Forges de Charleville-Mézières', 'chat_token_quota' => 1], ['name' => 'Ski club de Lanildut', 'chat_token_quota' => 1]],
            $this->em->getConnection()->fetchAllAssociative('SELECT name, chat_token_quota FROM association ORDER BY name'),
        );
    }

    public function testEveryUserHasAnEmailOnExampleCom(): void
    {
        AppStory::load();

        self::assertSame(
            [],
            $this->em->getConnection()->fetchFirstColumn("SELECT email FROM app_user WHERE email NOT LIKE '%@example.com'"),
        );
    }

    public function testItLoadsACategoryOfEachProcessingModeInEachAssociation(): void
    {
        AppStory::load();

        self::assertSame(
            [
                ['processing_mode' => 'individual', 'count' => 2],
                ['processing_mode' => 'pooled', 'count' => 2],
                ['processing_mode' => 'quantity', 'count' => 2],
            ],
            $this->em->getConnection()->fetchAllAssociative('SELECT processing_mode, COUNT(DISTINCT association_id) AS count FROM category GROUP BY processing_mode ORDER BY processing_mode'),
        );
    }

    public function testItLoadsEquipmentOfEachProcessingModeInEachAssociation(): void
    {
        AppStory::load();

        self::assertSame(
            [
                ['processing_mode' => 'individual', 'associations' => 2, 'units' => 0],
                ['processing_mode' => 'pooled', 'associations' => 2, 'units' => 98],
                ['processing_mode' => 'quantity', 'associations' => 2, 'units' => 0],
            ],
            $this->em->getConnection()->fetchAllAssociative(
                'SELECT c.processing_mode, COUNT(DISTINCT e.association_id) AS associations, COUNT(u.id) AS units
                FROM equipment e
                JOIN category c ON c.id = e.category_id
                LEFT JOIN equipment_unit u ON u.equipment_id = e.id
                GROUP BY c.processing_mode
                ORDER BY c.processing_mode',
            ),
        );
    }

    public function testItLoadsTheFleetOfTheSailingClub(): void
    {
        AppStory::load();

        self::assertSame(
            [
                'Bateaux moteur' => 'Abeille Forges, Le semi, Newmatic 360 15 CV, Newmatic 360 25 CV',
                'Catamarans' => 'Erplast M CDV, Erplast M Club',
                'Cuisine / Bar' => 'Eco cup CVVFCM',
                'Dériveurs' => 'Declics, Lasers XD régate',
                'Gilets' => 'Gilets Aqua Vet L (2008), Gilets Aqua Vet XL (2008), Gilets Houat nature XS (2017), Gilets Tribord BA50N L (2022), Gilets Tribord BA50N M (2022), Gilets Tribord BA50N XL (2022), Gilets Tribord BA50N XXL (2024)',
                'Habitables' => 'Sprinto Club',
            ],
            $this->em->getConnection()->fetchAllKeyValue(
                "SELECT c.name, string_agg(e.name, ', ' ORDER BY e.name)
                FROM equipment e
                JOIN category c ON c.id = e.category_id
                JOIN association a ON a.id = e.association_id
                WHERE a.name LIKE 'Club de Voile%'
                GROUP BY c.name
                ORDER BY c.name",
            ),
        );
    }

    public function testItLoadsTheLifeJacketsOfTheInventorySheetOfTheSailingClub(): void
    {
        AppStory::load();
        $connection = $this->em->getConnection();
        $lifeJackets = "FROM equipment_unit u JOIN equipment e ON e.id = u.equipment_id JOIN category c ON c.id = e.category_id WHERE c.name = 'Gilets'";

        self::assertSame(
            ['in_service' => 78, 'missing' => 2, 'out_of_service' => 1],
            $connection->fetchAllKeyValue("SELECT u.state, COUNT(*) {$lifeJackets} GROUP BY u.state ORDER BY u.state"),
        );
        self::assertSame(
            ['M005' => 'out_of_service', 'XL004' => 'missing', 'XL009' => 'missing'],
            $connection->fetchAllKeyValue("SELECT u.label, u.state {$lifeJackets} AND u.state <> 'in_service' ORDER BY u.label"),
        );
    }

    public function testItLoadsTheStatusCommentsOfTheUnitsOutOfService(): void
    {
        AppStory::load();

        self::assertSame(
            [
                '2' => 'Coque percée à l’étrave.',
                '207653' => 'Mât fissuré au niveau du vit-de-mulet.',
                'M005' => 'Boucle sous-cutale : clips HS.',
            ],
            $this->em->getConnection()->fetchAllKeyValue(
                "SELECT u.label, u.status_comment FROM equipment_unit u WHERE u.status_comment IS NOT NULL AND u.label IN ('M005', '2', '207653') ORDER BY u.label",
            ),
        );
    }

    public function testItLoadsAClosedInventoryOfEachLifeJacketEquipment(): void
    {
        AppStory::load();
        $connection = $this->em->getConnection();

        self::assertSame(
            [['status' => 'closed', 'count' => 8]],
            $connection->fetchAllAssociative('SELECT status, COUNT(*) AS count FROM inventory GROUP BY status'),
        );
        self::assertSame(
            ['L1' => 'in_service', 'M1' => 'in_service', 'M2' => 'out_of_service', 'S1' => 'in_service', 'XL1' => 'missing'],
            $connection->fetchAllKeyValue("SELECT u.label, u.state FROM equipment_unit u JOIN equipment e ON e.id = u.equipment_id WHERE e.name = 'Gilets 50 N' ORDER BY u.label"),
        );
    }

    public function testItLoadsTheMaintenanceSpreadsheetOfTheMotorBoats(): void
    {
        AppStory::load();
        $connection = $this->em->getConnection();

        self::assertSame(
            [
                ['name' => 'Le semi', 'date' => '2026-04-01', 'count' => 2],
                ['name' => 'Le semi', 'date' => '2027-01-15', 'count' => 4],
                ['name' => 'Newmatic 360 15 CV', 'date' => '2026-04-01', 'count' => 1],
                ['name' => 'Newmatic 360 15 CV', 'date' => '2026-07-01', 'count' => 2],
                ['name' => 'Newmatic 360 15 CV', 'date' => '2027-01-15', 'count' => 4],
                ['name' => 'Newmatic 360 25 CV', 'date' => '2026-04-01', 'count' => 1],
                ['name' => 'Newmatic 360 25 CV', 'date' => '2027-01-15', 'count' => 3],
            ],
            $connection->fetchAllAssociative('SELECT e.name, o.date, COUNT(*) AS count FROM maintenance_operation o JOIN equipment e ON e.id = o.equipment_id JOIN category c ON c.id = e.category_id WHERE o.maintenance_id IS NULL AND c.name = \'Bateaux moteur\' GROUP BY e.name, o.date ORDER BY e.name, o.date'),
        );
        self::assertSame(
            [
                ['name' => 'Le semi', 'date' => '2026-01-17', 'performer_name' => 'Yohan', 'operations' => 3, 'total' => 7072],
                ['name' => 'Le semi', 'date' => '2026-02-14', 'performer_name' => 'Yohan', 'operations' => 1, 'total' => 1311],
                ['name' => 'Newmatic 360 15 CV', 'date' => '2025-07-26', 'performer_name' => 'Yohan', 'operations' => 3, 'total' => 1600],
                ['name' => 'Newmatic 360 15 CV', 'date' => '2026-01-17', 'performer_name' => 'Yohan', 'operations' => 4, 'total' => 8024],
                ['name' => 'Newmatic 360 25 CV', 'date' => '2026-01-17', 'performer_name' => 'Yohan', 'operations' => 1, 'total' => 2800],
                ['name' => 'Newmatic 360 25 CV', 'date' => '2026-02-14', 'performer_name' => 'Yohan', 'operations' => 1, 'total' => 1311],
            ],
            $connection->fetchAllAssociative(
                'SELECT e.name, m.date, m.performer_name, COUNT(o.id) AS operations, SUM(o.cost) AS total FROM maintenance m JOIN equipment e ON e.id = m.equipment_id JOIN category c ON c.id = e.category_id JOIN maintenance_operation o ON o.maintenance_id = m.id WHERE c.name = \'Bateaux moteur\' GROUP BY e.name, m.date, m.performer_name ORDER BY e.name, m.date',
            ),
        );
        self::assertSame(
            ['Bougies' => 'Vidange à faire', 'Filtre à essence' => 'Nettoyage sans remplacement'],
            $connection->fetchAllKeyValue("SELECT o.name, o.remark FROM maintenance_operation o JOIN maintenance m ON m.id = o.maintenance_id WHERE m.date = '2025-07-26' AND o.remark IS NOT NULL ORDER BY o.name"),
        );
    }

    public function testItLoadsTheAttributesOfTheMotorBoatsAndOfTheDinghies(): void
    {
        AppStory::load();
        $connection = $this->em->getConnection();
        // The values of each equipment or unit, in the order of the attributes of its category.
        $values = static fn (string $table, string $label): array => $connection->fetchAllNumeric(
            \sprintf(
                "SELECT x.%1\$s, a.attribute->>'name', x.attribute_values->>(a.attribute->>'id')
                FROM %2\$s x JOIN equipment e ON e.id = %3\$s JOIN category c ON c.id = e.category_id
                CROSS JOIN LATERAL jsonb_array_elements(c.attributes) WITH ORDINALITY AS a(attribute, rank)
                WHERE c.name = :category AND x.attribute_values->>(a.attribute->>'id') IS NOT NULL
                ORDER BY x.%1\$s, a.rank",
                $label,
                $table,
                'equipment' === $table ? 'x.id' : 'x.equipment_id',
            ),
            ['category' => 'equipment' === $table ? 'Bateaux moteur' : 'Dériveurs'],
        );

        self::assertSame(
            ['Marque', 'Modèle', 'N° de série moteur', 'Puissance (CV)', 'Filtre à huile', 'Filtre à essence', 'Bougies', 'Kit entretien'],
            $connection->fetchFirstColumn("SELECT a->>'name' FROM category c, jsonb_array_elements(c.attributes) a WHERE c.name = 'Bateaux moteur'"),
        );
        self::assertSame(
            [
                ['Le semi', 'Marque', 'Mercury'], ['Le semi', 'Modèle', '25CV EFI'], ['Le semi', 'Puissance (CV)', '25'], ['Le semi', 'Filtre à huile', '8M0162831'], ['Le semi', 'Filtre à essence', '8M0088825'], ['Le semi', 'Bougies', 'DCPR6E'], ['Le semi', 'Kit entretien', '8M0120839'],
                ['Newmatic 360 15 CV', 'Marque', 'Mercury'], ['Newmatic 360 15 CV', 'Modèle', '15CV EFI'], ['Newmatic 360 15 CV', 'N° de série moteur', '1R044748'], ['Newmatic 360 15 CV', 'Puissance (CV)', '15'], ['Newmatic 360 15 CV', 'Filtre à huile', '8M0162831'], ['Newmatic 360 15 CV', 'Filtre à essence', '8537331'], ['Newmatic 360 15 CV', 'Bougies', 'DCPR6E'], ['Newmatic 360 15 CV', 'Kit entretien', '8M0151469'],
                ['Newmatic 360 25 CV', 'Marque', 'Mercury'], ['Newmatic 360 25 CV', 'Modèle', '25CV EFI'], ['Newmatic 360 25 CV', 'N° de série moteur', '1R029555'], ['Newmatic 360 25 CV', 'Puissance (CV)', '25'], ['Newmatic 360 25 CV', 'Filtre à huile', '8M0162831'], ['Newmatic 360 25 CV', 'Filtre à essence', '8M0088825'], ['Newmatic 360 25 CV', 'Bougies', 'DCPR6E'], ['Newmatic 360 25 CV', 'Kit entretien', '8M0120839'],
            ],
            $values('equipment', 'name'),
        );
        self::assertSame(
            [['Lasers XD régate', 'Taille de voile', 'Radial']],
            $connection->fetchAllNumeric("SELECT e.name, a->>'name', e.attribute_values->>(a->>'id') FROM equipment e JOIN category c ON c.id = e.category_id, jsonb_array_elements(c.attributes) a WHERE c.name = 'Dériveurs' AND e.attribute_values->>(a->>'id') IS NOT NULL"),
        );
        self::assertSame([['207653', 'Taille de voile', 'Standard']], $values('equipment_unit', 'label'), 'The units 207665, 207666 and 207696 take the value of the equipment.');
    }

    public function testTheAdminOfTheSailingClubHasTwoConversationsWithTheAssistant(): void
    {
        AppStory::load();
        $connection = $this->em->getConnection();

        self::assertSame(
            [['email' => 'cvvfcm@example.com', 'conversations' => 2, 'messages' => 5, 'pending' => 1]],
            $connection->fetchAllAssociative("SELECT u.email, COUNT(DISTINCT c.id) AS conversations, COUNT(m.id) AS messages, COUNT(m.id) FILTER (WHERE m.action_status = 'pending') AS pending FROM conversation c JOIN app_user u ON u.id = c.user_id JOIN conversation_message m ON m.conversation_id = c.id GROUP BY u.email"),
        );
        self::assertEquals(9740, $connection->fetchOne('SELECT SUM(input_tokens + output_tokens) FROM chat_usage'));
    }

    public function testItLoadsPendingDefectReportsOnAUnitAndOnAnIndividualEquipment(): void
    {
        AppStory::load();

        self::assertSame(
            [
                ['title' => 'Boucle cassée', 'status' => 'pending', 'name' => 'Gilets 50 N', 'label' => 'M1'],
                ['title' => 'Boucle sous-cutale décousue', 'status' => 'pending', 'name' => 'Gilets Tribord BA50N M (2022)', 'label' => 'M007'],
                ['title' => 'Le moteur cale au ralenti', 'status' => 'pending', 'name' => 'Newmatic 360 25 CV', 'label' => null],
                ['title' => 'Voyant moteur allumé', 'status' => 'pending', 'name' => 'Minibus 9 places', 'label' => null],
            ],
            $this->em->getConnection()->fetchAllAssociative(
                'SELECT r.title, r.status, e.name, u.label FROM defect_report r JOIN equipment e ON e.id = r.equipment_id LEFT JOIN equipment_unit u ON u.id = r.equipment_unit_id ORDER BY r.title',
            ),
        );
    }
}
