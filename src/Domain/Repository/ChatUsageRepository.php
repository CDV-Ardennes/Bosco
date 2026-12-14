<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Model\ChatUsage;
use App\Domain\ValueObject\Id\AssociationId;

interface ChatUsageRepository
{
    public function save(ChatUsage $usage): void;

    /**
     * The input and output tokens that the association used since its first message.
     */
    public function totalForAssociation(AssociationId $associationId): int;

    /**
     * @return array<string, int> the tokens used by each association that used some, by association id
     */
    public function totalsByAssociation(): array;
}
