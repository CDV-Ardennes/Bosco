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
                ['processing_mode' => 'pooled', 'associations' => 2, 'units' => 10],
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

    public function testItLoadsAClosedInventoryOfThePooledEquipment(): void
    {
        AppStory::load();
        $connection = $this->em->getConnection();

        self::assertSame(
            [['status' => 'closed', 'count' => 2]],
            $connection->fetchAllAssociative('SELECT status, COUNT(*) AS count FROM inventory GROUP BY status'),
        );
        self::assertSame(
            ['L1' => 'in_service', 'M1' => 'in_service', 'M2' => 'out_of_service', 'S1' => 'in_service', 'XL1' => 'missing'],
            $connection->fetchAllKeyValue('SELECT DISTINCT label, state FROM equipment_unit ORDER BY label'),
        );
    }

    public function testItLoadsPendingDefectReportsOnAUnitAndOnTheMinibus(): void
    {
        AppStory::load();

        self::assertSame(
            [
                ['title' => 'Boucle cassée', 'status' => 'pending', 'name' => 'Gilets 50 N', 'label' => 'M1'],
                ['title' => 'Voyant moteur allumé', 'status' => 'pending', 'name' => 'Minibus 9 places', 'label' => null],
            ],
            $this->em->getConnection()->fetchAllAssociative(
                'SELECT DISTINCT r.title, r.status, e.name, u.label FROM defect_report r JOIN equipment e ON e.id = r.equipment_id LEFT JOIN equipment_unit u ON u.id = r.equipment_unit_id ORDER BY r.title',
            ),
        );
    }
}
