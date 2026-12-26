<?php
declare(strict_types=1);

namespace App\Infrastructure\Tenant;

use App\Domain\Exception\AssociationException;
use App\Domain\Exception\UserException;
use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\UserId;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Resolves an Association or a User argument of a platform page from the {id} of the route, in the whole platform
 * (ADR 0035). An unknown id gives a 404. The routes of the platform pages have a name that starts with "admin_": on
 * any other route, the AssociationValueResolver and the AggregateValueResolver keep the search in one association.
 *
 * The priority is higher than theirs (150 and 140), because they expect a {slug}.
 */
#[AutoconfigureTag('controller.argument_value_resolver', ['priority' => 160])]
final readonly class PlatformValueResolver implements ValueResolverInterface
{
    public function __construct(
        private AssociationRepository $associationRepository,
        private UserRepository $userRepository,
    ) {
    }

    /**
     * @return iterable<Association|User>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $type = $argument->getType();
        $id = $request->attributes->get('id');
        if (!\is_string($id)
            || !\in_array($type, [Association::class, User::class], true)
            || !str_starts_with($request->attributes->getString('_route'), 'admin_')
            // The logged-in user is a User too: the resolver of Symfony gives it.
            || [] !== $argument->getAttributesOfType(CurrentUser::class)
        ) {
            return [];
        }

        try {
            return [Association::class === $type
                ? $this->associationRepository->get(new AssociationId($id))
                : $this->userRepository->getById(new UserId($id))];
        } catch (AssociationException|UserException|ValueObjectException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
    }
}
