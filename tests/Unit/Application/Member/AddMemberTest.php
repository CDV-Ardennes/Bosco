<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Member;

use App\Application\Member\AddMember;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Domain\Service\MemberMailer;
use App\Domain\ValueObject\Email;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;

#[CoversClass(AddMember::class)]
final class AddMemberTest extends MemberUseCaseTestCase
{
    public function testItSavesTheMemberThenSendsTheWelcomeEmail(): void
    {
        $saved = null;
        $repository = $this->createMock(UserRepository::class);
        $repository->expects($this->once())->method('save')->willReturnCallback(static function (User $user) use (&$saved): void {
            $saved = $user;
        });
        $mailer = $this->createMock(MemberMailer::class);
        $mailer->expects($this->once())->method('sendWelcome')->willReturnCallback(static function (User $user) use (&$saved): void {
            self::assertSame($saved, $user, 'The member is saved before the email.');
        });

        $member = new AddMember($repository, $mailer, self::createStub(LoggerInterface::class))($this->association, new Email('paul@example.com'), Role::AssociationAdmin);

        self::assertSame($saved, $member);
        self::assertSame('paul@example.com', $member->email->value);
        self::assertSame(Role::AssociationAdmin, $member->role);
        self::assertTrue($member->isMemberOf($this->association));
        self::assertNull($member->firstName);
        self::assertNull($member->lastName);
    }

    public function testAFailedEmailIsLoggedAndTheMemberStays(): void
    {
        $mailer = self::createStub(MemberMailer::class);
        $mailer->method('sendWelcome')->willThrowException(new \RuntimeException('SMTP down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        $member = new AddMember(self::createStub(UserRepository::class), $mailer, $logger)($this->association, new Email('paul@example.com'), Role::User);

        self::assertSame('paul@example.com', $member->email->value);
    }
}
