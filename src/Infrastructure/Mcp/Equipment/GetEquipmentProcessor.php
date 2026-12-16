<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Infrastructure\Mcp\CurrentMember;

/**
 * @implements ProcessorInterface<GetEquipmentInput, GetEquipment>
 */
final readonly class GetEquipmentProcessor implements ProcessorInterface
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private GetEquipmentView $view,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): GetEquipment
    {
        return $this->view->of($this->equipmentRepository->get($this->currentMember->association()->id, new EquipmentId($data->equipmentId)));
    }
}
