<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use App\Domain\Model\Association;
use App\Domain\Model\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The member that the personal access token of the MCP request acts for, and their association (ADR 0021). The tools
 * never receive an association in their input: the token gives it.
 */
final readonly class CurrentMember
{
    public function __construct(private Security $security)
    {
    }

    public function user(): User
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || null === $user->association) {
            throw new AccessDeniedException('The MCP tools need a member of an association.');
        }

        return $user;
    }

    public function association(): Association
    {
        $association = $this->user()->association;
        \assert(null !== $association);

        return $association;
    }
}
