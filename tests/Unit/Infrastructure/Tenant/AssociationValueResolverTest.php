<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Tenant;

use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Tenant\AssociationValueResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(AssociationValueResolver::class)]
final class AssociationValueResolverTest extends TestCase
{
    private AssociationValueResolver $resolver;
    private Association $association;

    protected function setUp(): void
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));
        $this->association = Association::register('Club de voile', $slugGenerator);

        $associationRepository = self::createStub(AssociationRepository::class);
        $associationRepository->method('getBySlug')->willReturnCallback(
            fn (Slug $slug): Association => 'club-de-voile' === $slug->value
                ? $this->association
                : throw AssociationException::notFoundBySlug($slug),
        );
        $this->resolver = new AssociationValueResolver($associationRepository);
    }

    public function testItResolvesTheAssociationFromTheSlug(): void
    {
        $resolved = $this->resolver->resolve($this->request('club-de-voile'), $this->argument(Association::class));

        self::assertSame([$this->association], $resolved);
    }

    #[TestWith(['unknown'])]
    #[TestWith(['Not A Slug'])]
    public function testItThrowsANotFoundExceptionForAnUnknownOrInvalidSlug(string $slug): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->resolver->resolve($this->request($slug), $this->argument(Association::class));
    }

    public function testADeactivatedAssociationIsNotFound(): void
    {
        $this->association->deactivate();

        $this->expectException(NotFoundHttpException::class);

        $this->resolver->resolve($this->request('club-de-voile'), $this->argument(Association::class));
    }

    public function testItLooksUpTheAssociationOncePerRequest(): void
    {
        $associationRepository = $this->createMock(AssociationRepository::class);
        $associationRepository->expects($this->once())->method('getBySlug')->willReturn($this->association);
        $resolver = new AssociationValueResolver($associationRepository);
        $request = $this->request('club-de-voile');

        self::assertSame([$this->association], $resolver->resolve($request, $this->argument(Association::class)));
        self::assertSame($this->association, $resolver->association($request));
    }

    public function testItIgnoresAnArgumentOfAnotherType(): void
    {
        self::assertSame([], $this->resolver->resolve($this->request('club-de-voile'), $this->argument(User::class)));
    }

    public function testItIgnoresARouteWithoutSlug(): void
    {
        self::assertSame([], $this->resolver->resolve(new Request(), $this->argument(Association::class)));
    }

    private function request(string $slug): Request
    {
        return new Request(attributes: ['slug' => $slug]);
    }

    private function argument(string $type): ArgumentMetadata
    {
        return new ArgumentMetadata('association', $type, false, false, null);
    }
}
