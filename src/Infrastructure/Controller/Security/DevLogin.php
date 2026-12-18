<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Security;

use App\Domain\Exception\ValueObjectException;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Logs a user of the fixtures in without Coupée, for the end-to-end tests and the screenshots (ADR 0034). The route
 * exists in the dev environment only.
 */
#[Route('/_dev/connexion/{email}', name: 'dev_login', methods: ['GET'], env: 'dev')]
final readonly class DevLogin
{
    public function __construct(
        private UserRepository $userRepository,
        private Security $security,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(string $email): RedirectResponse
    {
        try {
            $user = $this->userRepository->findByEmail(new Email($email));
        } catch (ValueObjectException) {
            $user = null;
        }

        $this->security->login($user ?? throw new NotFoundHttpException(), 'oidc_login', 'main');

        return new RedirectResponse($this->urls->generate('dashboard'));
    }
}
