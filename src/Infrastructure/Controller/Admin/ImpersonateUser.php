<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Admin;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Starts and ends the impersonation of a user (ADR 0036). The switch_user listener of the firewall answers the request
 * before this controller, which only gets a request without the "_switch_user" field.
 */
#[Route('/admin/utilisateurs/impersonation', name: 'admin_user_impersonation', methods: ['POST'])]
#[IsGranted('ROLE_SUPER_ADMIN')]
final readonly class ImpersonateUser
{
    public function __invoke(): never
    {
        throw new BadRequestHttpException('The "_switch_user" field is missing.');
    }
}
