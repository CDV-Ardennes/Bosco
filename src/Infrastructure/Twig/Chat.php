<?php
declare(strict_types=1);

namespace App\Infrastructure\Twig;

use App\Application\Chat\ChatAvailability;
use App\Domain\Exception\CategoryException;
use App\Domain\Exception\EquipmentException;
use App\Domain\Exception\MaintenanceException;
use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationMessage;
use App\Domain\Model\ConversationRole;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\StorageLocationRepository;
use App\Domain\ValueObject\Id\CategoryId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\MaintenanceOperationId;
use App\Infrastructure\Form\ChatMessageType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * The chat panel of the layout (ADR 0024).
 */
final readonly class Chat
{
    public function __construct(
        private ChatAvailability $chatAvailability,
        private AuthorizationCheckerInterface $authorizationChecker,
        private FormFactoryInterface $formFactory,
        private CategoryRepository $categoryRepository,
        private EquipmentRepository $equipmentRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private StorageLocationRepository $storageLocationRepository,
    ) {
    }

    #[AsTwigFunction('chat_form')]
    public function form(): FormView
    {
        return $this->formFactory->create(ChatMessageType::class)->createView();
    }

    /**
     * The layout shows the panel when the instance has a key and the association has tokens left, except during an
     * impersonation (ADR 0036).
     */
    #[AsTwigFunction('chat_enabled')]
    public function enabled(Association $association): bool
    {
        return !$this->authorizationChecker->isGranted('IS_IMPERSONATOR') && $this->chatAvailability->isAvailable($association);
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
     * units, the equipment and units per state, and per attribute the values given and the values that go to the notes
     * because they don't match the type of the attribute (ADR 0027), and the names of the locations that the import would
     * create now, which is empty once the import has run. The model wrote the arguments, so a value of the
     * wrong type counts as missing, and an unknown attribute is not counted: the tool refuses the call anyway.
     *
     * @return array{equipment: int, categories: array<string, int>, units: int, states: array<string, int>, attributes: array<string, array{values: int, notes: int}>, newLocations: list<string>}
     */
    #[AsTwigFunction('chat_import_totals')]
    public function importTotals(ConversationMessage $action): array
    {
        $categories = [];
        foreach ($this->categoryRepository->listByAssociation($action->conversation->association->id) as $category) {
            $categories[(string) $category->id] = $category;
        }

        $totals = ['equipment' => 0, 'categories' => [], 'units' => 0, 'states' => [], 'attributes' => [], 'newLocations' => []];
        $locationNames = [];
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
            self::countAttributeValues($totals['attributes'], $category, $row['attributes'] ?? null);
            $locationNames[] = $row['location'] ?? null;
            foreach ($units as $unit) {
                $unitState = \is_array($unit) && \is_string($unit['state'] ?? null) ? $unit['state'] : $state;
                ++$totals['units'];
                $totals['states'][$unitState] = ($totals['states'][$unitState] ?? 0) + 1;
                self::countAttributeValues($totals['attributes'], $category, \is_array($unit) ? $unit['attributes'] ?? null : null);
                $locationNames[] = \is_array($unit) ? $unit['location'] ?? null : null;
            }
        }
        $totals['newLocations'] = $this->newLocations($action->conversation->association, $locationNames);
        ksort($totals['categories']);
        // In the order of the attributes in their categories: the arguments of a call are stored in jsonb, which sorts
        // the keys of an object.
        $order = [];
        foreach ($categories as $category) {
            foreach ($category->attributes as $position => $attribute) {
                $order[$attribute->name] = min($order[$attribute->name] ?? $position, $position);
            }
        }
        uksort($totals['attributes'], static fn (string $a, string $b): int => ($order[$a] ?? 0) <=> ($order[$b] ?? 0));

        return $totals;
    }

    /**
     * The name of the category of an add_category_attributes call, for its confirmation card. An id that the
     * association doesn't have shows "?", and the tool refuses the call anyway.
     */
    #[AsTwigFunction('chat_category_name')]
    public function categoryName(ConversationMessage $action): string
    {
        $id = $action->toolArguments['categoryId'] ?? null;
        try {
            return \is_string($id) ? $this->categoryRepository->get($action->conversation->association->id, new CategoryId($id))->name : '?';
        } catch (CategoryException|ValueObjectException) {
            return '?';
        }
    }

    /**
     * The equipment and the operations of a plan_maintenance_operation or record_maintenance call, for its
     * confirmation card (ADR 0026). The planned operations are given by id: the card shows their names. An id that the
     * association doesn't have shows "?", and the tool refuses the call anyway.
     *
     * @return array{equipment: ?string, operations: list<array{name: string, planned: bool, remark: ?string, cost: ?int}>} the cost in euro cents
     */
    #[AsTwigFunction('chat_maintenance_summary')]
    public function maintenanceSummary(ConversationMessage $action): array
    {
        $associationId = $action->conversation->association->id;
        $arguments = $action->toolArguments ?? [];

        $equipment = null;
        if (\is_string($arguments['equipmentId'] ?? null)) {
            try {
                $equipment = $this->equipmentRepository->get($associationId, new EquipmentId($arguments['equipmentId']))->name;
            } catch (EquipmentException|ValueObjectException) {
                $equipment = '?';
            }
        }

        $operations = [];
        $planned = $arguments['plannedOperations'] ?? [];
        foreach (\is_array($planned) ? $planned : [] as $row) {
            if (!\is_array($row)) {
                continue;
            }
            try {
                $operation = $this->maintenanceOperationRepository->get($associationId, new MaintenanceOperationId(\is_string($row['id'] ?? null) ? $row['id'] : ''));
                $name = $operation->name;
                $remark = \array_key_exists('remark', $row) ? $row['remark'] : $operation->remark;
            } catch (MaintenanceException|ValueObjectException) {
                $name = '?';
                $remark = $row['remark'] ?? null;
            }
            $operations[] = ['name' => $name, 'planned' => true, 'remark' => \is_string($remark) ? $remark : null, 'cost' => \is_int($row['cost'] ?? null) ? $row['cost'] : null];
        }
        $extra = $arguments['extraOperations'] ?? [];
        foreach (\is_array($extra) ? $extra : [] as $row) {
            if (\is_array($row)) {
                $operations[] = [
                    'name' => \is_string($row['name'] ?? null) ? $row['name'] : '?',
                    'planned' => false,
                    'remark' => \is_string($row['remark'] ?? null) ? $row['remark'] : null,
                    'cost' => \is_int($row['cost'] ?? null) ? $row['cost'] : null,
                ];
            }
        }

        return ['equipment' => $equipment, 'operations' => $operations];
    }

    /**
     * The names that no location of the association has, each one once, without regard to case, like the import.
     *
     * @param list<mixed> $names
     *
     * @return list<string>
     */
    private function newLocations(Association $association, array $names): array
    {
        $known = [];
        foreach ($this->storageLocationRepository->listByAssociation($association->id) as $location) {
            $known[mb_strtolower($location->name)] = true;
        }

        $new = [];
        foreach ($names as $name) {
            $name = \is_string($name) ? trim($name) : '';
            $key = mb_strtolower($name);
            if ('' !== $name && !isset($known[$key])) {
                $known[$key] = true;
                $new[] = $name;
            }
        }

        return $new;
    }

    /**
     * @param array<string, array{values: int, notes: int}> $totals by attribute name
     */
    private static function countAttributeValues(array &$totals, ?Category $category, mixed $attributes): void
    {
        if (null === $category || !\is_array($attributes)) {
            return;
        }

        foreach ($attributes as $name => $value) {
            try {
                $attribute = $category->attributeByName((string) $name);
            } catch (CategoryException) {
                continue;
            }
            try {
                $inNotes = 0;
                if (null === $attribute->type->validValue($value)) {
                    continue;
                }
            } catch (ValueObjectException) {
                $inNotes = 1;
            }
            $count = $totals[$attribute->name] ?? ['values' => 0, 'notes' => 0];
            $totals[$attribute->name] = ['values' => $count['values'] + 1, 'notes' => $count['notes'] + $inNotes];
        }
    }
}
