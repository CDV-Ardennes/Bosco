<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Domain\Repository\AssociationRepository;
use App\Domain\ValueObject\Id\AssociationId;

/**
 * A super admin sets the prepaid chatbot tokens of an association, in millions. Raising the quota adds tokens: the
 * usage counts from the first message of the association (ADR 0024).
 */
final readonly class ChangeChatQuota
{
    public function __construct(private AssociationRepository $associationRepository)
    {
    }

    public function __invoke(AssociationId $associationId, int $millions): void
    {
        $association = $this->associationRepository->get($associationId);
        $association->changeChatTokenQuota($millions);
        $this->associationRepository->save($association);
    }
}
