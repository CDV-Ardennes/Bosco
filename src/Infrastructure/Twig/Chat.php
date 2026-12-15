<?php
declare(strict_types=1);

namespace App\Infrastructure\Twig;

use App\Application\Chat\ChatAvailability;
use App\Domain\Model\Association;
use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationMessage;
use App\Domain\Model\ConversationRole;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Infrastructure\Form\ChatMessageType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Twig\Attribute\AsTwigFunction;

/**
 * The chat panel of the layout (ADR 0024).
 */
final readonly class Chat
{
    public function __construct(
        private ChatAvailability $chatAvailability,
        private FormFactoryInterface $formFactory,
        private CategoryRepository $categoryRepository,
    ) {
    }

    #[AsTwigFunction('chat_form')]
    public function form(): FormView
    {
        return $this->formFactory->create(ChatMessageType::class)->createView();
    }

    /**
     * The layout shows the panel when the instance has a key and the association has tokens left.
     */
    #[AsTwigFunction('chat_enabled')]
    public function enabled(Association $association): bool
    {
        return $this->chatAvailability->isAvailable($association);
    }

    /**
     * The messages that the panel shows: the messages of the user, the answers with a text, and the actions. The
     * results of the reads are for the model only.
     *
     * @return list<ConversationMessage>
     */
    #[AsTwigFunction('chat_visible_messages')]
    public function visibleMessages(Conversation $conversation): array
    {
        return array_values(array_filter(
            $conversation->messages(),
            static fn (ConversationMessage $message): bool => match ($message->role) {
                ConversationRole::User => true,
                ConversationRole::Assistant => '' !== trim($message->content),
                ConversationRole::Tool => null !== $message->actionStatus,
            },
        ));
    }

    /**
     * The totals of the rows of an import_equipment call, for its confirmation card: the equipment per category, the
     * units, and the equipment and units per state. The model wrote the arguments, so a value of the wrong type counts
     * as missing: the tool refuses the call anyway.
     *
     * @return array{equipment: int, categories: array<string, int>, units: int, states: array<string, int>}
     */
    #[AsTwigFunction('chat_import_totals')]
    public function importTotals(ConversationMessage $action): array
    {
        $categories = [];
        foreach ($this->categoryRepository->listByAssociation($action->conversation->association->id) as $category) {
            $categories[(string) $category->id] = $category;
        }

        $totals = ['equipment' => 0, 'categories' => [], 'units' => 0, 'states' => []];
        $rows = $action->toolArguments['rows'] ?? [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $category = $categories[\is_string($row['categoryId'] ?? null) ? strtolower($row['categoryId']) : ''] ?? null;
            $name = $category->name ?? '?';
            ++$totals['equipment'];
            $totals['categories'][$name] = ($totals['categories'][$name] ?? 0) + 1;

            $state = \is_string($row['state'] ?? null) ? $row['state'] : EquipmentState::InService->value;
            $units = \is_array($row['units'] ?? null) ? $row['units'] : [];
            if (ProcessingMode::Pooled !== $category?->processingMode) {
                $totals['states'][$state] = ($totals['states'][$state] ?? 0) + 1;
            }
            foreach ($units as $unit) {
                $unitState = \is_array($unit) && \is_string($unit['state'] ?? null) ? $unit['state'] : $state;
                ++$totals['units'];
                $totals['states'][$unitState] = ($totals['states'][$unitState] ?? 0) + 1;
            }
        }
        ksort($totals['categories']);

        return $totals;
    }
}
