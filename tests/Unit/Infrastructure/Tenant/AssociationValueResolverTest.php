<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Tenant;

use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Infrastructure\Tenant\AssociationValueResolver;
use App\Tests\Double\InMemoryAssociationRepository;
use App\Tests\Double\StubSlugGenerator;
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
        $associations = new InMemoryAssociationRepository();
        $this->association = Association::register('Club de voile', new StubSlugGenerator('club-de-voile'));
        $associations->save($this->association);
        $this->resolver = new AssociationValueResolver($associations);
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
