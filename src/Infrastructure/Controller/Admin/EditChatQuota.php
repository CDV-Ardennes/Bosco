<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Admin;

use App\Application\Chat\ChangeChatQuota;
use App\Domain\Model\Association;
use App\Domain\Repository\ChatUsageRepository;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Form\ChatQuotaData;
use App\Infrastructure\Form\ChatQuotaType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * A super admin sets the chatbot quota of an association, and sees its usage (ADR 0024). The quota of the demo
 * changes too, so that a super admin can stop its costs before the reset of the night (ADR 0035).
 */
#[Route(
    '/admin/associations/{id}/quota',
    name: 'admin_association_chat_quota',
    requirements: ['id' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[IsGranted('ROLE_SUPER_ADMIN')]
final readonly class EditChatQuota
{
    public function __construct(
        private Flash $flash,
        private ChatUsageRepository $chatUsageRepository,
        private ChangeChatQuota $changeChatQuota,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, Request $request): Response
    {
        $data = new ChatQuotaData();
        $data->quota = $association->chatTokenQuota;
        $form = $this->formFactory->create(ChatQuotaType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            ($this->changeChatQuota)($association->id, (int) $data->quota);

            $this->flash->success('admin.association.chat_quota.flash.changed');

            return new RedirectResponse($this->urls->generate('admin_association_show', ['id' => (string) $association->id]), Response::HTTP_SEE_OTHER);
        }

        return new Response(
            $this->twig->render('admin/association/chat_quota.html.twig', [
                'association' => $association,
                'usage' => $this->chatUsageRepository->totalForAssociation($association->id),
                'form' => $form->createView(),
            ]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
