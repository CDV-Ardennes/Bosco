<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Tenant;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\Inventory;
use App\Domain\Model\User;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\Repository\PersonalAccessTokenRepository;
use App\Domain\Repository\StorageLocationRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Infrastructure\Tenant\AggregateValueResolver;
use App\Infrastructure\Tenant\AssociationValueResolver;
use App\Tests\Unit\Application\Inventory\InventoryUseCaseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[CoversClass(AggregateValueResolver::class)]
final class AggregateValueResolverTest extends InventoryUseCaseTestCase
{
    private Equipment $equipment;
    private Inventory $inventory;
    private User $member;
    private AggregateValueResolver $resolver;

    protected function setUp(): void
    {
        $this->equipment = self::individual();
        $this->inventory = self::inventoryOf($this->equipment);

        $associationRepository = self::createStub(AssociationRepository::class);
        $associationRepository->method('getBySlug')->willReturn($this->equipment->association);
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturnCallback(
            fn (AssociationId $associationId, EquipmentId $id): Equipment => $id->equals($this->equipment->id) ? $this->equipment : throw EquipmentException::notFound($associationId, $id),
        );
        $inventoryRepository = self::createStub(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($this->inventory);
        $this->member = User::forAssociation($this->equipment->association, new Email('jane@example.com'));
        $userRepository = self::createStub(UserRepository::class);
        $userRepository->method('get')->willReturn($this->member);

        $this->resolver = new AggregateValueResolver(
            new AssociationValueResolver($associationRepository),
            self::createStub(CategoryRepository::class),
            self::createStub(DefectReportRepository::class),
            $equipmentRepository,
            $inventoryRepository,
            self::createStub(MaintenanceRepository::class),
            self::createStub(MaintenanceOperationRepository::class),
            self::createStub(PersonalAccessTokenRepository::class),
            self::createStub(StorageLocationRepository::class),
            $userRepository,
        );
    }

    public function testItResolvesAnAggregateFromTheIdOfTheRoute(): void
    {
        $resolved = $this->resolver->resolve($this->request(['id' => (string) $this->equipment->id]), self::argument('equipment', Equipment::class));

        self::assertSame([$this->equipment], $resolved);
    }

    public function testItResolvesAnAggregateFromTheAttributeNamedAfterTheArgument(): void
    {
        $request = $this->request(['id' => (string) $this->equipment->id, 'inventoryId' => (string) $this->inventory->id]);

        self::assertSame([$this->inventory], $this->resolver->resolve($request, self::argument('inventory', Inventory::class)));
    }

    public function testAnInventoryOfAnotherEquipmentIsNotFound(): void
    {
        $request = $this->request(['id' => (string) EquipmentId::create(), 'inventoryId' => (string) InventoryId::create()]);

        $this->expectException(NotFoundHttpException::class);

        $this->resolver->resolve($request, self::argument('inventory', Inventory::class));
    }

    public function testAnUnknownIdIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->resolver->resolve($this->request(['id' => (string) EquipmentId::create()]), self::argument('equipment', Equipment::class));
    }

    public function testItResolvesAMemberOfTheAssociation(): void
    {
        $resolved = $this->resolver->resolve($this->request(['id' => (string) $this->member->id]), self::argument('member', User::class));

        self::assertSame([$this->member], $resolved);
    }

    public function testItLeavesTheLoggedInUserToSymfony(): void
    {
        $argument = new ArgumentMetadata('user', User::class, false, false, null, attributes: [new CurrentUser()]);

        self::assertSame([], $this->resolver->resolve($this->request(['id' => (string) $this->member->id]), $argument));
    }

    public function testItIgnoresAnArgumentOfAnotherTypeOrARouteWithoutId(): void
    {
        self::assertSame([], $this->resolver->resolve($this->request(['id' => (string) $this->equipment->id]), self::argument('date', \DateTimeImmutable::class)));
        self::assertSame([], $this->resolver->resolve($this->request([]), self::argument('equipment', Equipment::class)));
    }

    /**
     * @param array<string, string> $attributes
     */
    private function request(array $attributes): Request
    {
        return new Request(attributes: ['slug' => 'club-de-voile'] + $attributes);
    }

    private static function argument(string $name, string $type): ArgumentMetadata
    {
        return new ArgumentMetadata($name, $type, false, false, null);
    }
}
