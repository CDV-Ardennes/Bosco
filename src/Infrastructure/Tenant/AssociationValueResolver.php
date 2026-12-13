<?php
declare(strict_types=1);

namespace App\Infrastructure\Tenant;

use App\Domain\Exception\AssociationException;
use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\Association;
use App\Domain\Repository\AssociationRepository;
use App\Domain\ValueObject\Slug;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Resolves an Association argument from the {slug} prefix of the route (ADR 0007).
 *
 * The priority is higher than the one of the Doctrine EntityValueResolver (110), which would otherwise
 * look up the association with the {id} attribute of the route.
 */
#[AutoconfigureTag('controller.argument_value_resolver', ['priority' => 150])]
final readonly class AssociationValueResolver implements ValueResolverInterface
{
    public function __construct(private AssociationRepository $associationRepository)
    {
    }

    /**
     * @return iterable<Association>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if (Association::class !== $argument->getType() || !\is_string($slug = $request->attributes->get('slug'))) {
            return [];
        }

        try {
            return [$this->associationRepository->getBySlug(new Slug($slug))];
        } catch (ValueObjectException|AssociationException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
    }
}
