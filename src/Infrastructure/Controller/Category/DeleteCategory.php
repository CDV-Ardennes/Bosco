<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Category;

use App\Application\Inventory\DeleteCategory as DeleteCategoryUseCase;
use App\Domain\Exception\CategoryException;
use App\Domain\Model\Association;
use App\Domain\ValueObject\Id\CategoryId;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The forms use the stateless token "submit" (config/packages/form.yaml), and so does this action.
#[Route(
    '/{slug}/categories/{id}/delete',
    name: 'category_delete',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class DeleteCategory
{
    public function __construct(
        private Flash $flash,
        private DeleteCategoryUseCase $deleteCategory,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, string $id): Response
    {
        try {
            ($this->deleteCategory)($association->id, new CategoryId($id));
        } catch (CategoryException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $this->flash->success('category.flash.deleted');

        return new RedirectResponse(
            $this->urls->generate('category_index', ['slug' => $association->slug->value]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
