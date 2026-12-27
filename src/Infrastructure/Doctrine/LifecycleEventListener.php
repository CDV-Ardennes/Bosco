<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Domain\Event\LifecycleEvent;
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
use App\Domain\Model\StorageLocation;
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
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Dispatches a lifecycle event for each entity that a flush creates, changes or deletes, with the logged-in user
 * (ADR 0013) and the super admin who impersonates them (ADR 0036). The listeners run during the flush, so what they
 * persist is saved in the same transaction.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final readonly class LifecycleEventListener
{
    /**
     * Fields that the changes leave out: the technical ones, the date of the last login of a user, and the token hashes,
     * which are secrets. An update of these fields only dispatches no event.
     */
    private const array IGNORED_FIELDS = ['id', 'createdAt', 'updatedAt', 'lastLoginAt', 'tokenHash'];

    public function __construct(
        private EventDispatcherInterface $dispatcher,
        private Security $security,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $actor = self::reference($em, $this->security->getUser());
        $token = $this->security->getToken();
        $impersonator = $token instanceof SwitchUserToken ? self::reference($em, $token->getOriginalToken()->getUser()) : null;
        $occurredAt = Clock::get()->now();
        $dispatch = function (object $entity, string $lifecycle, callable $changes) use ($actor, $impersonator, $occurredAt): void {
            $target = self::target($entity);
            if (null === $target) {
                return;
            }
            $changes = $changes();
            if ([] === $changes) {
                return;
            }

            [$association, $id, $parentId] = $target;
            $class = 'App\\Domain\\Event\\'.new \ReflectionClass($entity)->getShortName().$lifecycle;
            \assert(is_subclass_of($class, LifecycleEvent::class));
            $this->dispatcher->dispatch(new $class($association, $id, $changes, $actor, $occurredAt, $parentId, $impersonator));
        };

        // The UnitOfWork returns copies of its lists: the entities that the listeners persist are not visited.
        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            $dispatch($entity, 'Created', fn (): array => $this->changes($em, $entity, static fn (array $change): mixed => $change[1]));
        }
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            $dispatch($entity, 'Changed', fn (): array => $this->changes($em, $entity, static fn (array $change): array => $change));
        }
        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            $dispatch($entity, 'Deleted', static fn (): array => ['label' => self::label($entity)]);
        }
    }

    /**
     * The association, the id and the id of the parent of an entity, or null for an entity that is not followed. Each
     * followed entity has an event class per lifecycle in Domain/Event, named after it: EquipmentUnitCreated,
     * EquipmentUnitChanged, EquipmentUnitDeleted.
     *
     * @return array{?Association, string, ?string}|null
     */
    private static function target(object $entity): ?array
    {
        return match (true) {
            $entity instanceof Association => [$entity, (string) $entity->id, null],
            $entity instanceof User,
            $entity instanceof Category,
            $entity instanceof StorageLocation,
            $entity instanceof Equipment,
            $entity instanceof Inventory,
            $entity instanceof DefectReport,
            $entity instanceof Maintenance,
            $entity instanceof PersonalAccessToken => [$entity->association, (string) $entity->id, null],
            $entity instanceof EquipmentUnit => [$entity->equipment->association, (string) $entity->id, (string) $entity->equipment->id],
            $entity instanceof InventorySheet => [$entity->inventory->association, (string) $entity->id, (string) $entity->inventory->id],
            $entity instanceof MaintenanceOperation => [$entity->association, (string) $entity->id, null === $entity->maintenance ? null : (string) $entity->maintenance->id],
            default => null,
        };
    }

    /**
     * A short text that tells the reader what was deleted.
     */
    private static function label(object $entity): ?string
    {
        return match (true) {
            $entity instanceof Association, $entity instanceof Category, $entity instanceof Equipment, $entity instanceof StorageLocation => $entity->name,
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
            $metadata->hasAssociation($field) && \is_object($value) => self::target($value)[1] ?? throw new \LogicException(\sprintf('The field "%s" of %s references an entity that the audit log doesn\'t follow.', $field, $metadata->getName())),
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
    private static function reference(EntityManagerInterface $em, ?UserInterface $user): ?User
    {
        return $user instanceof User ? $em->getReference(User::class, $user->id) : null;
    }
}
