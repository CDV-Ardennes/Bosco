<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Event\RecordedEvent;
use App\Domain\Model\Association;
use App\Domain\Model\AuditLog;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuditLog::class)]
final class AuditLogTest extends TestCase
{
    public function testItRecordsAnEventWithItsActorAndTime(): void
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club'));
        $association = Association::register('Club', $slugGenerator);
        $actor = User::forAssociation($association, new Email('john@example.com'), 'John', 'Doe', 'hash');
        $category = new Category($association, 'Bateaux', ProcessingMode::Individual);
        $occurredAt = new \DateTimeImmutable('2026-12-13 10:00:00');

        $entry = AuditLog::record(new RecordedEvent($category->releaseEvents()[0], $actor, $occurredAt));

        self::assertSame($association, $entry->association);
        self::assertSame($actor, $entry->actor);
        self::assertSame('category.created', $entry->action);
        self::assertSame('category', $entry->targetType);
        self::assertSame((string) $category->id, $entry->targetId);
        self::assertSame(['name' => 'Bateaux', 'processing_mode' => 'individual', 'description' => null], $entry->changes);
        self::assertSame($occurredAt, $entry->occurredAt);
    }

    public function testEachEntryGetsADistinctIdentity(): void
    {
        $event = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin', 'hash')->releaseEvents()[0];
        $recorded = new RecordedEvent($event, null, new \DateTimeImmutable());

        self::assertNotEquals((string) AuditLog::record($recorded)->id, (string) AuditLog::record($recorded)->id);
    }
}
