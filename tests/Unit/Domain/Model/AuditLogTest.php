<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Event\CategoryChanged;
use App\Domain\Event\UserCreated;
use App\Domain\Model\Association;
use App\Domain\Model\AuditLog;
use App\Domain\Model\User;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuditLog::class)]
final class AuditLogTest extends TestCase
{
    private const string TARGET_ID = '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d';

    public function testItRecordsALifecycleEvent(): void
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club'));
        $association = Association::register('Club', $slugGenerator);
        $actor = User::forAssociation($association, new Email('john@example.com'), 'John', 'Doe');
        $impersonator = User::superAdmin(new Email('ada@example.com'));
        $occurredAt = new \DateTimeImmutable('2026-12-13 10:00:00');

        $entry = AuditLog::record(new CategoryChanged($association, self::TARGET_ID, ['name' => ['Bateaux', 'Voiliers']], $actor, $occurredAt, impersonator: $impersonator));

        self::assertSame($association, $entry->association);
        self::assertSame($actor, $entry->actor);
        self::assertSame($impersonator, $entry->impersonator);
        self::assertSame('category.changed', $entry->action);
        self::assertSame('category', $entry->targetType);
        self::assertSame(self::TARGET_ID, $entry->targetId);
        self::assertSame(['name' => ['Bateaux', 'Voiliers']], $entry->changes);
        self::assertSame($occurredAt, $entry->occurredAt);
    }

    public function testItRecordsTheStartAndTheEndOfAnImpersonation(): void
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club'));
        $association = Association::register('Club', $slugGenerator);
        $user = User::forAssociation($association, new Email('john@example.com'), 'John', 'Doe');
        $impersonator = User::superAdmin(new Email('ada@example.com'));
        $occurredAt = new \DateTimeImmutable('2026-12-27 10:00:00');

        $started = AuditLog::impersonationStarted($user, $impersonator, $occurredAt);
        $ended = AuditLog::impersonationEnded($user, $impersonator, $occurredAt);

        self::assertSame('user.impersonation_started', $started->action);
        self::assertSame('user.impersonation_ended', $ended->action);
        foreach ([$started, $ended] as $entry) {
            self::assertSame($association, $entry->association);
            self::assertSame($user, $entry->actor);
            self::assertSame($impersonator, $entry->impersonator);
            self::assertSame('user', $entry->targetType);
            self::assertSame((string) $user->id, $entry->targetId);
            self::assertSame([], $entry->changes);
            self::assertSame($occurredAt, $entry->occurredAt);
        }
    }

    public function testEachEntryGetsADistinctIdentity(): void
    {
        $event = new UserCreated(null, self::TARGET_ID, ['email' => 'admin@example.com'], null, new \DateTimeImmutable());

        self::assertNotEquals((string) AuditLog::record($event)->id, (string) AuditLog::record($event)->id);
    }
}
