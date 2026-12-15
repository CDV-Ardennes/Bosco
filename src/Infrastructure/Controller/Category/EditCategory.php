<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Category;

use App\Application\Inventory\UpdateCategory;
use App\Domain\Exception\AttributeValuesDropped;
use App\Domain\Exception\CategoryException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\CategoryId;
use App\Infrastructure\Form\CategoryData;
use App\Infrastructure\Form\CategoryType;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route(
    '/{slug}/categories/{id}/edit',
    name: 'category_edit',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class EditCategory
{
    public function __construct(
        private CategoryRepository $categoryRepository,
        private EquipmentRepository $equipmentRepository,
        private UpdateCategory $updateCategory,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id, Request $request): Response
    {
        try {
            $category = $this->categoryRepository->get($association->id, new CategoryId($id));
        } catch (CategoryException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $data = CategoryData::fromCategory($category);
        $form = $this->formFactory->create(CategoryType::class, $data, [
            'processing_mode_locked' => $this->equipmentRepository->existsInCategory($association->id, $category->id),
        ])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->name && null !== $data->processingMode);
            try {
                ($this->updateCategory)(
                    $association->id,
                    $category->id,
                    $data->name,
                    $data->processingMode,
                    $data->description,
                    $data->attributeDefinitions($category),
                    $data->confirmedDrops,
                );
            } catch (AttributeValuesDropped $e) {
                // The form shows the number, and a second submission confirms it (ADR 0027).
                return $this->render($association, $category, $form, $e->count);
            }

            $session = $request->getSession();
            \assert($session instanceof FlashBagAwareSessionInterface);
            $session->getFlashBag()->add('success', 'category.flash.updated');

            return new RedirectResponse(
                $this->urls->generate('category_show', ['slug' => $association->slug->value, 'id' => (string) $category->id]),
                Response::HTTP_SEE_OTHER,
            );
        }

        return $this->render($association, $category, $form);
    }

    /**
     * @param FormInterface<CategoryData> $form
     */
    private function render(Association $association, Category $category, FormInterface $form, int $dropped = 0): Response
    {
        $view = $form->createView();
        if ($dropped > 0) {
            // A submitted form can't take new data: the view carries the number to confirm.
            $view['confirmedDrops']->vars['value'] = (string) $dropped;
        }

        return new Response(
            $this->twig->render('category/edit.html.twig', [
                'association' => $association,
                'category' => $category,
                'form' => $view,
                'dropped' => $dropped,
            ]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
