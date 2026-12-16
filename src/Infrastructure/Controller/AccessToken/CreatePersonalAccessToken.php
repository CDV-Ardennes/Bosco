<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\AccessToken;

use App\Application\AccessToken\IssuePersonalAccessToken;
use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Infrastructure\Form\PersonalAccessTokenData;
use App\Infrastructure\Form\PersonalAccessTokenType;
use App\Infrastructure\Security\PersonalAccessTokenVoter;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * Issues a personal access token. The page shows the secret once, in the response to the form: no redirect and no
 * flash message keep it (ADR 0021). The demo can't create a token (ADR 0032).
 */
#[Route('/{slug}/jetons/new', name: 'access_token_create', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET', 'POST'])]
#[IsGranted(PersonalAccessTokenVoter::CREATE, subject: 'association')]
final readonly class CreatePersonalAccessToken
{
    public function __construct(
        private IssuePersonalAccessToken $issuePersonalAccessToken,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private ClockInterface $clock,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, Request $request, #[CurrentUser] User $user): Response
    {
        $data = new PersonalAccessTokenData();
        $form = $this->formFactory->create(PersonalAccessTokenType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->label);
            $issued = ($this->issuePersonalAccessToken)($user, $data->label, $data->expiresAt($this->clock->now()));

            $response = new Response($this->twig->render('access_token/created.html.twig', [
                'association' => $association,
                'issued' => $issued,
                'mcp_url' => $this->urls->generate('_mcp_endpoint_default', [], UrlGeneratorInterface::ABSOLUTE_URL),
            ]), Response::HTTP_CREATED);
            // The page holds the secret: no cache may keep it.
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        }

        return new Response(
            $this->twig->render('access_token/new.html.twig', [
                'association' => $association,
                'form' => $form->createView(),
            ]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
