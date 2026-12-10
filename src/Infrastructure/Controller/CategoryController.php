<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Application\Inventory\CreateCategory;
use App\Application\Inventory\DeleteCategory;
use App\Application\Inventory\UpdateCategory;
use App\Domain\Exception\CategoryException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Repository\CategoryRepository;
use App\Domain\ValueObject\Id\CategoryId;
use App\Infrastructure\Form\CategoryData;
use App\Infrastructure\Form\CategoryType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/{slug}/categories', requirements: ['slug' => Requirement::ASCII_SLUG])]
final class CategoryController extends AbstractController
{
    public function __construct(
        private readonly CategoryRepository $categories,
        private readonly CreateCategory $createCategory,
        private readonly UpdateCategory $updateCategory,
        private readonly DeleteCategory $deleteCategory,
    ) {
    }

    #[Route('', name: 'category_index', methods: ['GET'])]
    public function index(Association $association): Response
    {
        return $this->render('category/index.html.twig', [
            'association' => $association,
            'categories' => $this->categories->listByAssociation($association->id),
        ]);
    }

    #[Route('/new', name: 'category_new', methods: ['GET', 'POST'])]
    public function new(Association $association, Request $request): Response
    {
        $data = new CategoryData($association->id);
        $form = $this->createForm(CategoryType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->name && null !== $data->processingMode);
            $category = ($this->createCategory)($association->id, $data->name, $data->processingMode, $data->description);
            $this->addFlash('success', 'category.flash.created');

            return $this->redirectToShow($association, $category);
        }

        return $this->render('category/new.html.twig', ['association' => $association, 'form' => $form]);
    }

    #[Route('/{id}', name: 'category_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(Association $association, string $id): Response
    {
        return $this->render('category/show.html.twig', [
            'association' => $association,
            'category' => $this->find($association, $id),
        ]);
    }

    #[Route('/{id}/edit', name: 'category_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function edit(Association $association, string $id, Request $request): Response
    {
        $category = $this->find($association, $id);
        $data = CategoryData::fromCategory($category);
        $form = $this->createForm(CategoryType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->name && null !== $data->processingMode);
            ($this->updateCategory)($association->id, $category->id, $data->name, $data->processingMode, $data->description);
            $this->addFlash('success', 'category.flash.updated');

            return $this->redirectToShow($association, $category);
        }

        return $this->render('category/edit.html.twig', [
            'association' => $association,
            'category' => $category,
            'form' => $form,
        ]);
    }

    // The forms use the stateless token "submit" (config/packages/form.yaml), and so does this action.
    #[Route('/{id}/delete', name: 'category_delete', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function delete(Association $association, string $id): Response
    {
        ($this->deleteCategory)($association->id, $this->find($association, $id)->id);
        $this->addFlash('success', 'category.flash.deleted');

        return $this->redirectToRoute('category_index', ['slug' => $association->slug->value], Response::HTTP_SEE_OTHER);
    }

    private function find(Association $association, string $id): Category
    {
        try {
            return $this->categories->get($association->id, new CategoryId($id));
        } catch (CategoryException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
    }

    private function redirectToShow(Association $association, Category $category): Response
    {
        return $this->redirectToRoute(
            'category_show',
            ['slug' => $association->slug->value, 'id' => (string) $category->id],
            Response::HTTP_SEE_OTHER,
        );
    }
}
