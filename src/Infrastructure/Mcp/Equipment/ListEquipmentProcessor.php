<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\EquipmentSearch;
use App\Domain\ValueObject\Id\CategoryId;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\InvalidToolInput;
use Pagerfanta\Exception\OutOfRangeCurrentPageException;

/**
 * @implements ProcessorInterface<ListEquipmentInput, ListEquipment>
 */
final readonly class ListEquipmentProcessor implements ProcessorInterface
{
    public const int MAX_PER_PAGE = 25;

    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ListEquipment
    {
        $search = new EquipmentSearch(
            null === $data->categoryId ? null : new CategoryId($data->categoryId),
            null === $data->processingMode ? null : (ProcessingMode::tryFrom($data->processingMode) ?? throw new InvalidToolInput('Unknown processing mode.')),
            null === $data->state ? null : (EquipmentState::tryFrom($data->state) ?? throw new InvalidToolInput('Unknown state.')),
            $data->query,
        );

        try {
            $pager = $this->equipmentRepository->search($this->currentMember->association()->id, $search, $data->page, self::MAX_PER_PAGE);
        } catch (OutOfRangeCurrentPageException) {
            throw new InvalidToolInput(\sprintf('The page %d does not exist.', $data->page));
        }

        return new ListEquipment(
            array_map(EquipmentSummary::fromEquipment(...), array_values(iterator_to_array($pager->getCurrentPageResults()))),
            $pager->getCurrentPage(),
            $pager->getNbPages(),
            $pager->getNbResults(),
        );
    }
}
