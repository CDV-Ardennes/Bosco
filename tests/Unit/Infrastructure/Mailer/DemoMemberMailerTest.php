<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Mailer;

use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\Service\MemberMailer;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Demo\DemoAssociation;
use App\Infrastructure\Mailer\DemoMemberMailer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DemoMemberMailer::class)]
final class DemoMemberMailerTest extends TestCase
{
    public function testItSendsTheWelcomeEmailOfAnAssociation(): void
    {
        $member = self::member('club-de-voile');
        $inner = $this->createMock(MemberMailer::class);
        $inner->expects($this->once())->method('sendWelcome')->with($member);

        new DemoMemberMailer($inner, new DemoAssociation('ski-club-de-lanildut'))->sendWelcome($member);
    }

    public function testTheDemoSendsNoEmail(): void
    {
        $inner = $this->createMock(MemberMailer::class);
        $inner->expects($this->never())->method('sendWelcome');

        new DemoMemberMailer($inner, new DemoAssociation('ski-club-de-lanildut'))->sendWelcome(self::member('ski-club-de-lanildut'));
    }

    private static function member(string $slug): User
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug($slug));

        return User::forAssociation(Association::register('Club', $slugGenerator), new Email('jane@example.com'));
    }
}
