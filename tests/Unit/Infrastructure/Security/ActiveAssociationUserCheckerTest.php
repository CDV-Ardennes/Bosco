<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Security\ActiveAssociationUserChecker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

#[CoversClass(ActiveAssociationUserChecker::class)]
final class ActiveAssociationUserCheckerTest extends TestCase
{
    #[DoesNotPerformAssertions]
    public function testItAcceptsASuperAdminAndTheMembersOfAnActiveAssociation(): void
    {
        $checker = new ActiveAssociationUserChecker();

        $checker->checkPreAuth(User::superAdmin(new Email('ada@example.com')));
        $checker->checkPreAuth(User::forAssociation(self::association('club-de-voile'), new Email('jane@example.com')));
    }

    public function testItRefusesTheMembersOfADeactivatedAssociation(): void
    {
        $association = self::association('club-de-voile');
        $association->deactivate();

        $this->expectExceptionObject(new CustomUserMessageAccountStatusException('login_failed.association_deactivated'));

        new ActiveAssociationUserChecker()->checkPreAuth(User::forAssociation($association, new Email('jane@example.com')));
    }

    private static function association(string $slug): Association
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug($slug));

        return Association::register('Club', $slugGenerator);
    }
}
