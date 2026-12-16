<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Contact;

use App\Application\Contact\SendContactMessage as SendContactMessageUseCase;
use App\Domain\Model\ContactSubject;
use App\Domain\ValueObject\Email;
use App\Infrastructure\Form\ContactData;
use App\Infrastructure\Form\ContactType;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * The public contact form of the platform (ADR 0031). Anyone can open it, logged in or not. The query parameter "sujet"
 * selects a subject when the form opens.
 */
#[Route('/contact', name: 'contact', methods: ['GET', 'POST'])]
final readonly class SendContactMessage
{
    public function __construct(
        private SendContactMessageUseCase $sendContactMessage,
        #[Target('contact')]
        private RateLimiterFactoryInterface $rateLimiterFactory,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Request $request, #[MapQueryParameter] string $sujet = ''): Response
    {
        if ($request->isMethod('POST') && !$this->rateLimiterFactory->create($request->getClientIp())->consume()->isAccepted()) {
            return new Response($this->twig->render('contact/rate_limited.html.twig'), Response::HTTP_TOO_MANY_REQUESTS);
        }

        $data = new ContactData();
        $data->subject = ContactSubject::tryFrom($sujet);
        $form = $this->formFactory->create(ContactType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->name && null !== $data->email && null !== $data->subject && null !== $data->message);
            ($this->sendContactMessage)($data->name, new Email($data->email), $data->subject, $data->association, $data->message);

            return new RedirectResponse($this->urls->generate('contact_confirmation'), Response::HTTP_SEE_OTHER);
        }

        return new Response(
            $this->twig->render('contact/new.html.twig', ['form' => $form->createView()]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
