<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\ValueObject\Id\UsageGuideTextId;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Doctrine\ORM\Mapping\UniqueConstraint;
use Symfony\Component\Clock\Clock;

/**
 * The text of a usage guide, which the assistant reads (ADR 0037). It is not a column of the equipment, because the
 * lists load whole equipment. It belongs to the path of its guide: the text of a replaced guide is never read.
 */
#[Entity]
#[Table(name: 'usage_guide_text')]
#[UniqueConstraint(name: 'usage_guide_text_guide_path', columns: ['guide_path'])]
class UsageGuideText
{
    use Timestamps;

    #[Id]
    #[Column(type: 'usage_guide_text_id')]
    public private(set) UsageGuideTextId $id;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Association $association;

    #[ManyToOne(targetEntity: Equipment::class)]
    #[JoinColumn(name: 'equipment_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Equipment $equipment;

    #[Column(length: 255)]
    public private(set) string $guidePath;

    /** Null until the end of the extraction. Empty when the guide has no readable text, such as a scanned PDF. */
    #[Column(type: 'text', nullable: true)]
    public private(set) ?string $content = null;

    /**
     * @throws \LogicException when the equipment has no usage guide
     */
    public function __construct(Equipment $equipment)
    {
        $this->id = UsageGuideTextId::create();
        $this->association = $equipment->association;
        $this->equipment = $equipment;
        $this->guidePath = $equipment->usageGuidePath ?? throw new \LogicException(\sprintf('The equipment "%s" has no usage guide.', $equipment->id));
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    public function record(string $content): void
    {
        $this->content = $content;
        $this->touch();
    }
}
