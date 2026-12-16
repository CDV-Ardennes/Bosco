<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Event;

use App\Domain\Event\AssociationCreated;
use App\Domain\Event\EquipmentUnitChanged;
use App\Domain\Event\LifecycleEvent;
use App\Domain\Event\PersonalAccessTokenDeleted;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LifecycleEvent::class)]
final class LifecycleEventTest extends TestCase
{
    /**
     * @return iterable<array{class-string<LifecycleEvent>, string, string}>
     */
    public static function events(): iterable
    {
        yield [AssociationCreated::class, 'association.created', 'association'];
        yield [EquipmentUnitChanged::class, 'equipment_unit.changed', 'equipment_unit'];
        yield [PersonalAccessTokenDeleted::class, 'personal_access_token.deleted', 'personal_access_token'];
    }

    /**
     * @param class-string<LifecycleEvent> $class
     */
    #[DataProvider('events')]
    public function testTheActionAndTheTargetTypeComeFromTheClassName(string $class, string $action, string $targetType): void
    {
        $event = new $class(null, '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d', [], null, new \DateTimeImmutable());

        self::assertSame($action, $event->action());
        self::assertSame($targetType, $event->targetType());
    }
}
