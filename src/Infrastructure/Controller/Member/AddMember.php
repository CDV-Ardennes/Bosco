<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Member;

use App\Application\Member\AddMember as AddMemberUseCase;
use App\Domain\Model\Association;
use App\Domain\ValueObject\Email;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Form\MemberData;
use App\Infrastructure\Form\MemberType;
use App\Infrastructure\Security\MemberVoter;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route('/{slug}/membres/new', name: 'member_create', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET', 'POST'])]
#[IsGranted(MemberVoter::MANAGE, subject: 'association')]
final readonly class AddMember
{
    public function __construct(
        private Flash $flash,
        private AddMemberUseCase $addMember,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, Request $request): Response
    {
        $data = new MemberData();
        $form = $this->formFactory->create(MemberType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->email && null !== $data->role);
            ($this->addMember)($association, new Email($data->email), $data->role);

            $this->flash->success('member.flash.added');

            return new RedirectResponse(
                $this->urls->generate('member_index', ['slug' => $association->slug->value]),
                Response::HTTP_SEE_OTHER,
            );
        }

        return new Response(
            $this->twig->render('member/new.html.twig', ['association' => $association, 'form' => $form->createView()]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
