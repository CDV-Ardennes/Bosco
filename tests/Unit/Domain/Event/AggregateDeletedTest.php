<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Event;

use App\Domain\Event\AggregateDeleted;
use App\Domain\Model\Association;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AggregateDeleted::class)]
final class AggregateDeletedTest extends TestCase
{
    public function testItNamesTheActionAfterTheTargetTypeAndKeepsTheLabel(): void
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club'));
        $association = Association::register('Club', $slugGenerator);

        $event = new AggregateDeleted($association, 'equipment', '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d', 'Minibus');

        self::assertSame($association, $event->association());
        self::assertSame('equipment.deleted', $event->action());
        self::assertSame('equipment', $event->targetType());
        self::assertSame('0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d', $event->targetId());
        self::assertSame(['label' => 'Minibus'], $event->changes());
    }
}
