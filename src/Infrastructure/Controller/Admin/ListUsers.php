<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Admin;

use App\Domain\Exception\ValueObjectException;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\Repository\UserSearch;
use App\Domain\ValueObject\Id\AssociationId;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * Every user of the platform, with a search on the name and the email, and a filter by association (ADR 0035).
 */
#[Route('/admin/utilisateurs', name: 'admin_user_index', methods: ['GET'])]
#[IsGranted('ROLE_SUPER_ADMIN')]
final readonly class ListUsers
{
    public const int MAX_PER_PAGE = 25;

    public function __construct(
        private UserRepository $userRepository,
        private AssociationRepository $associationRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(#[MapQueryParameter] string $q = '', #[MapQueryParameter] string $association = '', #[MapQueryParameter] int $page = 1): Response
    {
        // The form sends an empty association for « Toutes les associations ».
        try {
            $associationId = '' === $association ? null : new AssociationId($association);
        } catch (ValueObjectException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        return new Response($this->twig->render('admin/user/index.html.twig', [
            'pager' => $this->userRepository->search(new UserSearch($q, $associationId), $page, self::MAX_PER_PAGE),
            'associations' => $this->associationRepository->listAll(),
            'query' => $q,
            'association_id' => $association,
        ]));
    }
}
