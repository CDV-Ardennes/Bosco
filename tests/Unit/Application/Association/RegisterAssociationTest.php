<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Association;

use App\Application\Association\RegisterAssociation;
use App\Application\Member\SendWelcomeEmail;
use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\Service\MemberMailer;
use App\Domain\Service\SlugGenerator;
use App\Domain\Service\TransactionRunner;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(RegisterAssociation::class)]
final class RegisterAssociationTest extends TestCase
{
    /** @var list<string> */
    private array $steps = [];
    private ?User $admin = null;

    public function testItSavesTheAssociationAndItsAdminInOneTransactionThenSendsTheEmail(): void
    {
        $association = $this->registerAssociation()('Club de voile', new Email('lea@example.com'), new Slug('cvvf'));

        self::assertSame(['begin', 'association', 'admin', 'commit', 'email'], $this->steps);
        self::assertSame('cvvf', $association->slug->value);
        self::assertSame(Role::AssociationAdmin, $this->admin?->role);
        self::assertTrue($this->admin->isMemberOf($association));
    }

    public function testItSendsNoEmailWhenTheTransactionFails(): void
    {
        try {
            $this->registerAssociation(new \RuntimeException('The database is down.'))('Club de voile', new Email('lea@example.com'));
            self::fail('The exception is not caught.');
        } catch (\RuntimeException) {
            self::assertSame(['begin', 'association'], $this->steps);
        }
    }

    private function registerAssociation(?\Throwable $failure = null): RegisterAssociation
    {
        $associationRepository = self::createStub(AssociationRepository::class);
        $associationRepository->method('save')->willReturnCallback(function (Association $association): void {
            $this->steps[] = 'association';
        });
        $userRepository = self::createStub(UserRepository::class);
        $userRepository->method('save')->willReturnCallback(function (User $user) use ($failure): void {
            if (null !== $failure) {
                throw $failure;
            }
            $this->steps[] = 'admin';
            $this->admin = $user;
        });
        $transactionRunner = self::createStub(TransactionRunner::class);
        $transactionRunner->method('run')->willReturnCallback(function (callable $operation): mixed {
            $this->steps[] = 'begin';
            $result = $operation();
            $this->steps[] = 'commit';

            return $result;
        });
        $mailer = self::createStub(MemberMailer::class);
        $mailer->method('sendWelcome')->willReturnCallback(function (): void {
            $this->steps[] = 'email';
        });
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));

        return new RegisterAssociation($associationRepository, $userRepository, $slugGenerator, $transactionRunner, new SendWelcomeEmail($mailer, self::createStub(LoggerInterface::class)));
    }
}
