<?php
declare(strict_types=1);

namespace App\Infrastructure\Tenant;

use App\Domain\Exception\CategoryException;
use App\Domain\Exception\DefectReportException;
use App\Domain\Exception\EquipmentException;
use App\Domain\Exception\InventoryException;
use App\Domain\Exception\MaintenanceException;
use App\Domain\Exception\PersonalAccessTokenException;
use App\Domain\Exception\StorageLocationException;
use App\Domain\Exception\UserException;
use App\Domain\Model\Category;
use App\Domain\Model\DefectReport;
use App\Domain\Model\Equipment;
use App\Domain\Model\Inventory;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Model\PersonalAccessToken;
use App\Domain\Model\StorageLocation;
use App\Domain\Model\User;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\Repository\PersonalAccessTokenRepository;
use App\Domain\Repository\StorageLocationRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Id\CategoryId;
use App\Domain\ValueObject\Id\DefectReportId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\MaintenanceId;
use App\Domain\ValueObject\Id\MaintenanceOperationId;
use App\Domain\ValueObject\Id\PersonalAccessTokenId;
use App\Domain\ValueObject\Id\StorageLocationId;
use App\Domain\ValueObject\Id\UserId;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Resolves an aggregate argument of a tenant-scoped action, such as Equipment $equipment or User $member, in the
 * association of the route (ADR 0030). The id comes from the route attribute named after the argument ({inventoryId} for $inventory), or
 * from {id}. An unknown id gives a 404. An inventory must also belong to the equipment of {id}.
 *
 * The priority is between the one of the AssociationValueResolver (150) and the one of the Doctrine
 * EntityValueResolver (110), which would look up the entity without the association.
 */
#[AutoconfigureTag('controller.argument_value_resolver', ['priority' => 140])]
final readonly class AggregateValueResolver implements ValueResolverInterface
{
    public function __construct(
        private AssociationValueResolver $associationValueResolver,
        private CategoryRepository $categoryRepository,
        private DefectReportRepository $defectReportRepository,
        private EquipmentRepository $equipmentRepository,
        private InventoryRepository $inventoryRepository,
        private MaintenanceRepository $maintenanceRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private PersonalAccessTokenRepository $personalAccessTokenRepository,
        private StorageLocationRepository $storageLocationRepository,
        private UserRepository $userRepository,
    ) {
    }

    /**
     * @return iterable<object>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $type = $argument->getType();
        // The logged-in user is a User too: the resolver of Symfony gives it.
        if ([] !== $argument->getAttributesOfType(CurrentUser::class)) {
            return [];
        }
        $id = $request->attributes->get($argument->getName().'Id') ?? $request->attributes->get('id');
        if (!\is_string($id) || !\in_array($type, [Category::class, DefectReport::class, Equipment::class, Inventory::class, Maintenance::class, MaintenanceOperation::class, PersonalAccessToken::class, StorageLocation::class, User::class], true)) {
            return [];
        }

        $associationId = $this->associationValueResolver->association($request)->id;
        try {
            $aggregate = match ($type) {
                Category::class => $this->categoryRepository->get($associationId, new CategoryId($id)),
                DefectReport::class => $this->defectReportRepository->get($associationId, new DefectReportId($id)),
                Equipment::class => $this->equipmentRepository->get($associationId, new EquipmentId($id)),
                Inventory::class => $this->inventoryRepository->get($associationId, new InventoryId($id)),
                Maintenance::class => $this->maintenanceRepository->get($associationId, new MaintenanceId($id)),
                MaintenanceOperation::class => $this->maintenanceOperationRepository->get($associationId, new MaintenanceOperationId($id)),
                PersonalAccessToken::class => $this->personalAccessTokenRepository->get($associationId, new PersonalAccessTokenId($id)),
                StorageLocation::class => $this->storageLocationRepository->get($associationId, new StorageLocationId($id)),
                User::class => $this->userRepository->get($associationId, new UserId($id)),
            };
        } catch (CategoryException|DefectReportException|EquipmentException|InventoryException|MaintenanceException|PersonalAccessTokenException|StorageLocationException|UserException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        if ($aggregate instanceof Inventory && (string) $aggregate->equipment->id !== $request->attributes->get('id')) {
            throw new NotFoundHttpException('The inventory belongs to another equipment.');
        }

        return [$aggregate];
    }
}
