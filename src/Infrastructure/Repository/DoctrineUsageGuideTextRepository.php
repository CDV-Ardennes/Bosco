<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Model\UsageGuideText;
use App\Domain\Repository\UsageGuideTextRepository;
use App\Domain\ValueObject\Id\AssociationId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(UsageGuideTextRepository::class)]
final readonly class DoctrineUsageGuideTextRepository implements UsageGuideTextRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function find(AssociationId $associationId, string $guidePath): ?UsageGuideText
    {
        return $this->em->getRepository(UsageGuideText::class)->findOneBy(['association' => $associationId, 'guidePath' => $guidePath]);
    }

    public function save(UsageGuideText $text): void
    {
        $this->em->persist($text);
        $this->em->flush();
    }

    public function removeByGuidePath(AssociationId $associationId, string $guidePath): void
    {
        $text = $this->find($associationId, $guidePath);
        if (null !== $text) {
            $this->em->remove($text);
            $this->em->flush();
        }
    }
}
