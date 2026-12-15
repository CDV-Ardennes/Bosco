<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Doctrine;

use App\Domain\Model\Association;
use App\Domain\Model\AuditLog;
use App\Domain\Model\Category;
use App\Domain\Model\DefectReport;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\Inventory;
use App\Domain\Model\InventorySheet;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Model\PersonalAccessToken;
use App\Domain\Model\User;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use App\Infrastructure\Doctrine\Type\AuditLogIdType;
use App\Infrastructure\Doctrine\Type\CategoryIdType;
use App\Infrastructure\Doctrine\Type\DefectReportIdType;
use App\Infrastructure\Doctrine\Type\EmailType;
use App\Infrastructure\Doctrine\Type\EquipmentIdType;
use App\Infrastructure\Doctrine\Type\EquipmentUnitIdType;
use App\Infrastructure\Doctrine\Type\HostType;
use App\Infrastructure\Doctrine\Type\InventoryIdType;
use App\Infrastructure\Doctrine\Type\InventorySheetIdType;
use App\Infrastructure\Doctrine\Type\MaintenanceIdType;
use App\Infrastructure\Doctrine\Type\MaintenanceOperationIdType;
use App\Infrastructure\Doctrine\Type\ManufacturingYearType;
use App\Infrastructure\Doctrine\Type\PersonalAccessTokenIdType;
use App\Infrastructure\Doctrine\Type\RnaType;
use App\Infrastructure\Doctrine\Type\SiretType;
use App\Infrastructure\Doctrine\Type\SlugType;
use App\Infrastructure\Doctrine\Type\UserIdType;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaValidator;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MappingTest extends KernelTestCase
{
    /**
     * @param class-string<Type> $class
     */
    #[TestWith([AssociationIdType::NAME, AssociationIdType::class])]
    #[TestWith([UserIdType::NAME, UserIdType::class])]
    #[TestWith([CategoryIdType::NAME, CategoryIdType::class])]
    #[TestWith([EmailType::NAME, EmailType::class])]
    #[TestWith([SlugType::NAME, SlugType::class])]
    #[TestWith([RnaType::NAME, RnaType::class])]
    #[TestWith([SiretType::NAME, SiretType::class])]
    #[TestWith([HostType::NAME, HostType::class])]
    #[TestWith([EquipmentIdType::NAME, EquipmentIdType::class])]
    #[TestWith([EquipmentUnitIdType::NAME, EquipmentUnitIdType::class])]
    #[TestWith([ManufacturingYearType::NAME, ManufacturingYearType::class])]
    #[TestWith([AuditLogIdType::NAME, AuditLogIdType::class])]
    #[TestWith([InventoryIdType::NAME, InventoryIdType::class])]
    #[TestWith([InventorySheetIdType::NAME, InventorySheetIdType::class])]
    #[TestWith([DefectReportIdType::NAME, DefectReportIdType::class])]
    #[TestWith([PersonalAccessTokenIdType::NAME, PersonalAccessTokenIdType::class])]
    #[TestWith([MaintenanceIdType::NAME, MaintenanceIdType::class])]
    #[TestWith([MaintenanceOperationIdType::NAME, MaintenanceOperationIdType::class])]
    public function testCustomTypesAreRegistered(string $name, string $class): void
    {
        self::bootKernel();
        // Custom types live in the connection's TypeProvider, not the global Type registry
        $types = self::getContainer()->get(EntityManagerInterface::class)
            ->getConnection()
            ->getConfiguration()
            ->getTypeProvider();

        self::assertInstanceOf($class, $types->get($name));
    }

    /**
     * @param class-string $class
     */
    #[TestWith([Association::class])]
    #[TestWith([User::class])]
    #[TestWith([Category::class])]
    #[TestWith([Equipment::class])]
    #[TestWith([EquipmentUnit::class])]
    #[TestWith([AuditLog::class])]
    #[TestWith([Inventory::class])]
    #[TestWith([InventorySheet::class])]
    #[TestWith([DefectReport::class])]
    #[TestWith([PersonalAccessToken::class])]
    #[TestWith([Maintenance::class])]
    #[TestWith([MaintenanceOperation::class])]
    public function testEntitiesAreMappedWithoutErrors(string $class): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);

        self::assertSame([], new SchemaValidator($em)->validateClass($em->getClassMetadata($class)));
    }

    public function testTheUserReferencesItsAssociationThroughATypedForeignKey(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $mapping = $em->getClassMetadata(User::class)->getAssociationMapping('association');

        self::assertSame(Association::class, $mapping->targetEntity);
        self::assertSame(AssociationIdType::NAME, $em->getClassMetadata(Association::class)->getTypeOfField('id'));
    }
}
