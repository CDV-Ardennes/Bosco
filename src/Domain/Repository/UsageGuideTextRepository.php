<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Model\UsageGuideText;
use App\Domain\ValueObject\Id\AssociationId;

interface UsageGuideTextRepository
{
    /**
     * @param string $guidePath the path of the usage guide of an equipment
     *
     * @return UsageGuideText|null null when the extraction of the text has not started
     */
    public function find(AssociationId $associationId, string $guidePath): ?UsageGuideText;

    public function save(UsageGuideText $text): void;

    /**
     * Removes the text of a guide, if there is one.
     */
    public function removeByGuidePath(AssociationId $associationId, string $guidePath): void;
}
