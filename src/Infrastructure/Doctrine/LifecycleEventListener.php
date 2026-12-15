<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Domain\Event\AssociationChanged;
use App\Domain\Event\AssociationCreated;
use App\Domain\Event\AssociationDeleted;
use App\Domain\Event\CategoryChanged;
use App\Domain\Event\CategoryCreated;
use App\Domain\Event\CategoryDeleted;
use App\Domain\Event\DefectReportChanged;
use App\Domain\Event\DefectReportCreated;
use App\Domain\Event\DefectReportDeleted;
use App\Domain\Event\EquipmentChanged;
use App\Domain\Event\EquipmentCreated;
use App\Domain\Event\EquipmentDeleted;
use App\Domain\Event\EquipmentUnitChanged;
use App\Domain\Event\EquipmentUnitCreated;
use App\Domain\Event\EquipmentUnitDeleted;
use App\Domain\Event\InventoryChanged;
use App\Domain\Event\InventoryCreated;
use App\Domain\Event\InventoryDeleted;
use App\Domain\Event\InventorySheetChanged;
use App\Domain\Event\InventorySheetCreated;
use App\Domain\Event\InventorySheetDeleted;
use App\Domain\Event\LifecycleEvent;
use App\Domain\Event\MaintenanceChanged;
use App\Domain\Event\MaintenanceCreated;
use App\Domain\Event\MaintenanceDeleted;
use App\Domain\Event\MaintenanceOperationChanged;
use App\Domain\Event\MaintenanceOperationCreated;
use App\Domain\Event\MaintenanceOperationDeleted;
use App\Domain\Event\PersonalAccessTokenChanged;
use App\Domain\Event\PersonalAccessTokenCreated;
use App\Domain\Event\PersonalAccessTokenDeleted;
use App\Domain\Event\UserChanged;
use App\Domain\Event\UserCreated;
use App\Domain\Event\UserDeleted;
use App\Domain\Model\Association;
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
use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\AttributeValues;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\Clock;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Dispatches a lifecycle event for each entity that a flush creates, changes or deletes, with the logged-in user
 * (ADR 0013). The listeners run during the flush, so what they persist is saved in the same transaction.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final readonly class LifecycleEventListener
{
    /**
     * Fields that the changes leave out: the technical ones, and the password and token hashes, which are secrets. An
     * update of these fields only dispatches no event.
     */
    private const array IGNORED_FIELDS = ['id', 'createdAt', 'updatedAt', 'password', 'tokenHash'];

    public function __construct(
        private EventDispatcherInterface $dispatcher,
        private Security $security,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $actor = $this->actor($em);
        $occurredAt = Clock::get()->now();
        $dispatch = function (object $entity, string $lifecycle, array $changes) use ($actor, $occurredAt): void {
            $target = self::target($entity);
            if (null !== $target && [] !== $changes) {
                [$classes, $association, $id, $parentId] = $target;
                $this->dispatcher->dispatch(new ($classes[$lifecycle])($association, $id, $changes, $actor, $occurredAt, $parentId));
            }
        };

        // The UnitOfWork returns copies of its lists: the entities that the listeners persist are not visited.
        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            $dispatch($entity, 'created', $this->changes($em, $entity, static fn (array $change): mixed => $change[1]));
        }
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            $dispatch($entity, 'changed', $this->changes($em, $entity, static fn (array $change): array => $change));
        }
        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            $dispatch($entity, 'deleted', ['label' => self::label($entity)]);
        }
    }

    /**
     * The event classes, the association, the id and the id of the parent of an entity, or null for an entity that is not
     * followed.
     *
     * @return array{array{created: class-string<LifecycleEvent>, changed: class-string<LifecycleEvent>, deleted: class-string<LifecycleEvent>}, ?Association, string, ?string}|null
     */
    private static function target(object $entity): ?array
    {
        return match (true) {
            $entity instanceof Association => [
                ['created' => AssociationCreated::class, 'changed' => AssociationChanged::class, 'deleted' => AssociationDeleted::class],
                $entity,
                (string) $entity->id,
                null,
            ],
            $entity instanceof User => [
                ['created' => UserCreated::class, 'changed' => UserChanged::class, 'deleted' => UserDeleted::class],
                $entity->association,
                (string) $entity->id,
                null,
            ],
            $entity instanceof Category => [
                ['created' => CategoryCreated::class, 'changed' => CategoryChanged::class, 'deleted' => CategoryDeleted::class],
                $entity->association,
                (string) $entity->id,
                null,
            ],
            $entity instanceof Equipment => [
                ['created' => EquipmentCreated::class, 'changed' => EquipmentChanged::class, 'deleted' => EquipmentDeleted::class],
                $entity->association,
                (string) $entity->id,
                null,
            ],
            $entity instanceof EquipmentUnit => [
                ['created' => EquipmentUnitCreated::class, 'changed' => EquipmentUnitChanged::class, 'deleted' => EquipmentUnitDeleted::class],
                $entity->equipment->association,
                (string) $entity->id,
                (string) $entity->equipment->id,
            ],
            $entity instanceof Inventory => [
                ['created' => InventoryCreated::class, 'changed' => InventoryChanged::class, 'deleted' => InventoryDeleted::class],
                $entity->association,
                (string) $entity->id,
                null,
            ],
            $entity instanceof InventorySheet => [
                ['created' => InventorySheetCreated::class, 'changed' => InventorySheetChanged::class, 'deleted' => InventorySheetDeleted::class],
                $entity->inventory->association,
                (string) $entity->id,
                (string) $entity->inventory->id,
            ],
            $entity instanceof DefectReport => [
                ['created' => DefectReportCreated::class, 'changed' => DefectReportChanged::class, 'deleted' => DefectReportDeleted::class],
                $entity->association,
                (string) $entity->id,
                null,
            ],
            $entity instanceof Maintenance => [
                ['created' => MaintenanceCreated::class, 'changed' => MaintenanceChanged::class, 'deleted' => MaintenanceDeleted::class],
                $entity->association,
                (string) $entity->id,
                null,
            ],
            $entity instanceof MaintenanceOperation => [
                ['created' => MaintenanceOperationCreated::class, 'changed' => MaintenanceOperationChanged::class, 'deleted' => MaintenanceOperationDeleted::class],
                $entity->association,
                (string) $entity->id,
                null === $entity->maintenance ? null : (string) $entity->maintenance->id,
            ],
            $entity instanceof PersonalAccessToken => [
                ['created' => PersonalAccessTokenCreated::class, 'changed' => PersonalAccessTokenChanged::class, 'deleted' => PersonalAccessTokenDeleted::class],
                $entity->association,
                (string) $entity->id,
                null,
            ],
            default => null,
        };
    }

    /**
     * A short text that tells the reader what was deleted.
     */
    private static function label(object $entity): ?string
    {
        return match (true) {
            $entity instanceof Association, $entity instanceof Category, $entity instanceof Equipment => $entity->name,
            $entity instanceof User => $entity->email->value,
            $entity instanceof EquipmentUnit => $entity->label,
            $entity instanceof Inventory => $entity->equipment->name,
            $entity instanceof InventorySheet => $entity->unit->label ?? $entity->inventory->equipment->name,
            $entity instanceof DefectReport => $entity->title,
            $entity instanceof PersonalAccessToken => $entity->label,
            $entity instanceof Maintenance => $entity->equipment->name.(null === $entity->unit ? '' : ' '.$entity->unit->label).' '.$entity->date->format('Y-m-d'),
            $entity instanceof MaintenanceOperation => $entity->name,
            default => null,
        };
    }

    /**
     * @param callable(array{mixed, mixed}): mixed $pick what to keep of the [old, new] pair of a field
     *
     * @return array<string, mixed> by column name
     */
    private function changes(EntityManagerInterface $em, object $entity, callable $pick): array
    {
        if (null === self::target($entity)) {
            return [];
        }

        $metadata = $em->getClassMetadata($entity::class);
        $changes = [];
        foreach ($em->getUnitOfWork()->getEntityChangeSet($entity) as $field => $change) {
            if (!\is_array($change) || \in_array($field, self::IGNORED_FIELDS, true)) {
                continue;
            }
            [$old, $new] = $change;

            $column = $metadata->hasAssociation($field) ? $metadata->getSingleAssociationJoinColumnName($field) : $metadata->getColumnName($field);
            $changes[$column] = $pick([self::normalize($metadata, $field, $old), self::normalize($metadata, $field, $new)]);
        }
        ksort($changes);

        return $changes;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private static function normalize(ClassMetadata $metadata, string $field, mixed $value): mixed
    {
        return match (true) {
            null === $value, \is_scalar($value) => $value,
            $metadata->hasAssociation($field) && \is_object($value) => self::target($value)[2] ?? throw new \LogicException(\sprintf('The field "%s" of %s references an entity that the audit log doesn\'t follow.', $field, $metadata->getName())),
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format('date_immutable' === $metadata->getTypeOfField($field) ? 'Y-m-d' : 'Y-m-d H:i:s'),
            $value instanceof \Stringable => (string) $value,
            $value instanceof AttributeValues => $value->toArray(),
            \is_array($value) && array_is_list($value) && array_all($value, static fn (mixed $item): bool => $item instanceof AttributeDefinition) => array_map(static fn (mixed $definition): ?array => $definition instanceof AttributeDefinition ? $definition->toArray() : null, $value),
            \is_object($value) && property_exists($value, 'value') => self::normalize($metadata, $field, $value->value),
            default => throw new \LogicException(\sprintf('The field "%s" of %s has a value that the audit log cannot store.', $field, $metadata->getName())),
        };
    }

    /**
     * The user of the session is not always managed by this entity manager, so the event references it by id.
     */
    private function actor(EntityManagerInterface $em): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $em->getReference(User::class, $user->id) : null;
    }
}
