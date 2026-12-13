<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Domain\Event\AggregateDeleted;
use App\Domain\Event\DomainEvent;
use App\Domain\Event\RecordedEvent;
use App\Domain\Event\RecordsEvents;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\Clock;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Releases the events of the aggregates that a flush saves, and dispatches each one in a RecordedEvent with the
 * logged-in user (ADR 0013). The listeners run during the flush, so what they persist is saved in the same
 * transaction.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final readonly class DomainEventListener
{
    public function __construct(
        private EventDispatcherInterface $dispatcher,
        private Security $security,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $events = $this->releaseEvents($em);
        if ([] === $events) {
            return;
        }

        $actor = $this->actor($em);
        $occurredAt = Clock::get()->now();
        foreach ($events as $event) {
            $this->dispatcher->dispatch(new RecordedEvent($event, $actor, $occurredAt));
        }
    }

    /**
     * @return list<DomainEvent>
     */
    private function releaseEvents(EntityManagerInterface $em): array
    {
        $uow = $em->getUnitOfWork();
        $deletions = $uow->getScheduledEntityDeletions();
        $events = [];

        // The identity map holds the inserted, updated and deleted entities, and the entities that recorded an event
        // without a change of column. An uninitialized lazy object has recorded nothing, and reading it would load it.
        foreach ($uow->getIdentityMap() as $entities) {
            foreach ($entities as $entity) {
                if ($entity instanceof RecordsEvents && !$uow->isUninitializedObject($entity) && !\in_array($entity, $deletions, true)) {
                    array_push($events, ...$entity->releaseEvents());
                }
            }
        }

        foreach ($deletions as $entity) {
            if (!$entity instanceof RecordsEvents) {
                continue;
            }
            $entity->releaseEvents();
            if (null !== $deleted = self::deletionOf($entity)) {
                $events[] = $deleted;
            }
        }

        return $events;
    }

    /**
     * Deleting an association deletes its audit log (ON DELETE CASCADE), its deletion entry included, so it records
     * nothing.
     */
    private static function deletionOf(RecordsEvents $entity): ?AggregateDeleted
    {
        return match (true) {
            $entity instanceof Category => new AggregateDeleted($entity->association, 'category', (string) $entity->id, $entity->name),
            $entity instanceof Equipment => new AggregateDeleted($entity->association, 'equipment', (string) $entity->id, $entity->name),
            $entity instanceof User => new AggregateDeleted($entity->association, 'user', (string) $entity->id, $entity->email->value),
            $entity instanceof Association => null,
            default => throw new \LogicException(\sprintf('No deletion event for %s.', $entity::class)),
        };
    }

    /**
     * The user of the session is not always managed by this entity manager, so the entry references it by id.
     */
    private function actor(EntityManagerInterface $em): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $em->getReference(User::class, $user->id) : null;
    }
}
