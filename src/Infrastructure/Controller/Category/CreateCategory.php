<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Category;

use App\Application\Inventory\CreateCategory as CreateCategoryUseCase;
use App\Domain\Model\Association;
use App\Infrastructure\Form\CategoryData;
use App\Infrastructure\Form\CategoryType;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route('/{slug}/categories/new', name: 'category_new', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET', 'POST'])]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class CreateCategory
{
    public function __construct(
        private CreateCategoryUseCase $createCategory,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, Request $request): Response
    {
        $data = new CategoryData($association->id);
        $form = $this->formFactory->create(CategoryType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->name && null !== $data->processingMode);
            $category = ($this->createCategory)($association->id, $data->name, $data->processingMode, $data->description, $data->attributeDefinitions());

            $session = $request->getSession();
            \assert($session instanceof FlashBagAwareSessionInterface);
            $session->getFlashBag()->add('success', 'category.flash.created');

            return new RedirectResponse(
                $this->urls->generate('category_show', ['slug' => $association->slug->value, 'id' => (string) $category->id]),
                Response::HTTP_SEE_OTHER,
            );
        }

        return new Response(
            $this->twig->render('category/new.html.twig', ['association' => $association, 'form' => $form->createView()]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
