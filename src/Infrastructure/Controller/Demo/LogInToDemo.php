<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Demo;

use App\Domain\Exception\AssociationException;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\UserRepository;
use App\Infrastructure\Demo\DemoAssociation;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Logs the visitor in as the admin of the demo association, then opens its dashboard (ADR 0033). Every visitor shares
 * this account. Each login starts the guided tour of the dashboard.
 */
#[Route('/demo', name: 'demo', methods: ['POST'])]
#[IsCsrfTokenValid('submit')]
final readonly class LogInToDemo
{
    public function __construct(
        private DemoAssociation $demoAssociation,
        private AssociationRepository $associationRepository,
        private UserRepository $userRepository,
        private Security $security,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(): Response
    {
        if (!$this->demoAssociation->isEnabled()) {
            throw new NotFoundHttpException('The demo is off.');
        }

        try {
            $association = $this->associationRepository->getBySlug($this->demoAssociation->slug());
        } catch (AssociationException $exception) {
            throw new NotFoundHttpException('The demo association does not exist.', $exception);
        }

        $admin = $this->userRepository->listAdminsByAssociation($association->id)[0]
            ?? throw new NotFoundHttpException('The demo association has no admin.');
        $this->security->login($admin, 'oidc_login', 'main');

        return new RedirectResponse($this->urls->generate('association_dashboard', ['slug' => $association->slug->value, 'tutoriel' => 1]), Response::HTTP_SEE_OTHER);
    }
}
