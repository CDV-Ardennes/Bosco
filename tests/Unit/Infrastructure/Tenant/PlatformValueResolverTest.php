<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Tenant;

use App\Domain\Exception\AssociationException;
use App\Domain\Exception\UserException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\User;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\UserId;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Tenant\PlatformValueResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[CoversClass(PlatformValueResolver::class)]
final class PlatformValueResolverTest extends TestCase
{
    private Association $association;
    private User $user;
    private PlatformValueResolver $resolver;

    protected function setUp(): void
    {
        $this->association = self::association('club-de-voile');
        // The super admins still see a deactivated association.
        $this->association->deactivate();
        $this->user = User::superAdmin(new Email('ada@example.com'));

        $associationRepository = self::createStub(AssociationRepository::class);
        $associationRepository->method('get')->willReturnCallback(fn (AssociationId $id): Association => $id->equals($this->association->id) ? $this->association : throw AssociationException::notFound($id));
        $userRepository = self::createStub(UserRepository::class);
        $userRepository->method('getById')->willReturnCallback(fn (UserId $id): User => $id->equals($this->user->id) ? $this->user : throw UserException::notFoundOnPlatform($id));
        $this->resolver = new PlatformValueResolver($associationRepository, $userRepository);
    }

    public function testItResolvesAnAssociationAndAUserFromTheId(): void
    {
        self::assertSame([$this->association], $this->resolver->resolve(self::request((string) $this->association->id), self::argument(Association::class)));
        self::assertSame([$this->user], $this->resolver->resolve(self::request((string) $this->user->id), self::argument(User::class)));
    }

    /**
     * @param class-string $type
     */
    #[TestWith([Association::class, '019b5a00-0000-7000-8000-000000000000'])]
    #[TestWith([User::class, '019b5a00-0000-7000-8000-000000000000'])]
    #[TestWith([User::class, 'not-a-uuid'])]
    public function testAnUnknownIdIsNotFound(string $type, string $id): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->resolver->resolve(self::request($id), self::argument($type));
    }

    public function testItLeavesTheOtherArgumentsAndRoutesToTheOtherResolvers(): void
    {
        $id = (string) $this->user->id;

        self::assertSame([], $this->resolver->resolve(self::request($id, 'member_edit'), self::argument(User::class)));
        self::assertSame([], $this->resolver->resolve(self::request($id), self::argument(Category::class)));
        self::assertSame([], $this->resolver->resolve(self::request($id), self::argument(User::class, [new CurrentUser()])));
        self::assertSame([], $this->resolver->resolve(new Request(attributes: ['_route' => 'admin_user_index']), self::argument(User::class)));
    }

    private static function request(string $id, string $route = 'admin_user_edit'): Request
    {
        return new Request(attributes: ['id' => $id, '_route' => $route]);
    }

    /**
     * @param list<object> $attributes
     */
    private static function argument(string $type, array $attributes = []): ArgumentMetadata
    {
        return new ArgumentMetadata('argument', $type, false, false, null, attributes: $attributes);
    }

    private static function association(string $slug): Association
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug($slug));

        return Association::register('Club', $slugGenerator);
    }
}
