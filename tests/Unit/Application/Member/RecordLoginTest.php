<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Member;

use App\Application\Member\RecordLogin;
use App\Domain\Repository\UserRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Clock\MockClock;

#[CoversClass(RecordLogin::class)]
final class RecordLoginTest extends MemberUseCaseTestCase
{
    public function testItCopiesTheNamesAndRecordsTheDate(): void
    {
        $repository = $this->createMock(UserRepository::class);
        $repository->expects($this->once())->method('save')->with($this->member);

        new RecordLogin($repository, new MockClock(new \DateTimeImmutable('2026-12-18 09:30:00')))($this->member, 'Janet', 'Dow');

        self::assertSame('Janet', $this->member->firstName);
        self::assertSame('Dow', $this->member->lastName);
        self::assertEquals(new \DateTimeImmutable('2026-12-18 09:30:00'), $this->member->lastLoginAt);
    }
}
