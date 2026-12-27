<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\UsageGuide;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\UsageGuideTextRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Infrastructure\Mcp\CurrentMember;

/**
 * @implements ProcessorInterface<ReadUsageGuideInput, ReadUsageGuide>
 */
final readonly class ReadUsageGuideProcessor implements ProcessorInterface
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private UsageGuideTextRepository $usageGuideTextRepository,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ReadUsageGuide
    {
        $associationId = $this->currentMember->association()->id;
        $equipment = $this->equipmentRepository->get($associationId, new EquipmentId($data->equipmentId));

        return ReadUsageGuide::of(
            $equipment,
            null === $equipment->usageGuidePath ? null : $this->usageGuideTextRepository->find($associationId, $equipment->usageGuidePath),
        );
    }
}
