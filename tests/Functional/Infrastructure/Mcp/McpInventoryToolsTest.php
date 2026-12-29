<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Mcp;

use App\Application\AccessToken\IssuePersonalAccessToken;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Repository\NotificationRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Id\InventoryId;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The results, the corrections and the refusals of the inventory tools (ADR 0014, ADR 0021).
 */
final class McpInventoryToolsTest extends WebTestCase
{
    use McpClientTrait;

    private const string PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0\x1f\x15\xc4\x89\0\0\0\rIDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\0\0\0\0IEND\xaeB`\x82";

    private EntityManagerInterface $em;
    private Association $association;
    private string $token;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $admin = UserFactory::new()->associationAdmin()->create(['association' => $this->association]);
        $this->token = self::getContainer()->get(IssuePersonalAccessToken::class)($admin, 'Chatbot', null)->secret;
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testAUnitIsRecordedAsMissing(): void
    {
        $equipment = $this->pooled('M4', 'M5');
        $inventoryId = $this->startInventory($equipment);

        $draft = $this->callTool($this->token, 'record_inventory_sheet', ['inventoryId' => $inventoryId, 'unitLabel' => 'M4', 'result' => 'missing', 'comment' => 'Pas dans le local.']);

        self::assertSame(['draft', 'missing'], [self::at($draft, 'sheet.status'), self::at($draft, 'sheet.state')]);
        self::assertSame(EquipmentState::InService, $this->reloaded($equipment)->unitByLabel('M4')->state, 'A draft changes nothing.');

        $this->callTool($this->token, 'validate_inventory_sheet', ['inventoryId' => $inventoryId, 'sheetId' => self::text($draft, 'sheet.id')]);
        $this->callTool($this->token, 'record_inventory_sheet', ['inventoryId' => $inventoryId, 'unitLabel' => 'M5', 'result' => 'missing', 'validate' => true]);

        $equipment = $this->reloaded($equipment);
        self::assertSame([EquipmentState::Missing, EquipmentState::Missing], [$equipment->unitByLabel('M4')->state, $equipment->unitByLabel('M5')->state]);
        self::assertNull($equipment->unitByLabel('M4')->statusComment, 'The comment stays on the sheet.');
    }

    public function testASessionWithUnitsThatAreAlreadyMissingIsComplete(): void
    {
        $equipment = $this->pooled('XL004', 'XL006', 'XL009');
        $this->declareMissing($equipment, 'XL004', 'XL009');
        $inventoryId = $this->startInventory($equipment);

        $this->callTool($this->token, 'record_inventory_sheet', ['inventoryId' => $inventoryId, 'unitLabel' => 'XL004', 'result' => 'missing', 'validate' => true]);
        $this->callTool($this->token, 'record_inventory_sheet', ['inventoryId' => $inventoryId, 'unitLabel' => 'XL006', 'validate' => true]);
        $result = $this->callTool($this->token, 'record_inventory_sheet', ['inventoryId' => $inventoryId, 'unitLabel' => 'XL009', 'result' => 'missing', 'validate' => true]);

        self::assertTrue(self::at($result, 'inventory.complete'));
        self::assertSame([], self::at($result, 'inventory.remainingUnits'));
        self::assertSame(['missing', 'in_service', 'missing'], array_map(static fn ($unit): string => $unit->state->value, $this->reloaded($equipment)->units()));
    }

    public function testAMissingUnitThatIsPresentIsBackInService(): void
    {
        $equipment = $this->pooled('M4');
        $this->declareMissing($equipment, 'M4');

        $this->callTool($this->token, 'record_inventory_sheet', ['inventoryId' => $this->startInventory($equipment), 'unitLabel' => 'M4', 'result' => 'present', 'validate' => true]);

        self::assertSame(EquipmentState::InService, $this->reloaded($equipment)->unitByLabel('M4')->state);
    }

    public function testAnIndividualEquipmentIsRecordedAsMissingWithItsResult(): void
    {
        $equipment = $this->equipment(ProcessingMode::Individual);

        $this->callTool($this->token, 'record_inventory_sheet', ['inventoryId' => $this->startInventory($equipment), 'result' => 'missing', 'validate' => true]);

        self::assertSame(EquipmentState::Missing, $this->reloaded($equipment)->state);
    }

    /**
     * @param array<string, mixed> $first
     * @param array<string, mixed> $second
     */
    #[TestWith([ProcessingMode::Pooled, ['unitLabel' => 'M4', 'result' => 'present'], ['unitLabel' => 'M4', 'result' => 'out_of_service'], 'state', 'out_of_service'])]
    #[TestWith([ProcessingMode::Individual, ['state' => 'in_maintenance'], ['state' => 'missing'], 'state', 'missing'])]
    #[TestWith([ProcessingMode::Quantity, ['quantity' => 22], ['quantity' => 21], 'quantity', 21])]
    public function testASecondCallReplacesTheDraft(ProcessingMode $processingMode, array $first, array $second, string $field, string|int $expected): void
    {
        $equipment = ProcessingMode::Pooled === $processingMode ? $this->pooled('M4') : $this->equipment($processingMode);
        $inventoryId = $this->startInventory($equipment);
        $draft = $this->callTool($this->token, 'record_inventory_sheet', [...$first, 'inventoryId' => $inventoryId, 'comment' => 'Première note.', 'photoBase64' => base64_encode(self::PNG)]);

        $replaced = $this->callTool($this->token, 'record_inventory_sheet', [...$second, 'inventoryId' => $inventoryId, 'comment' => 'Corrigé.']);

        self::assertSame(self::at($draft, 'sheet.id'), self::at($replaced, 'sheet.id'));
        self::assertSame(['draft', $expected, 'Corrigé.', true], [self::at($replaced, 'sheet.status'), self::at($replaced, 'sheet.'.$field), self::at($replaced, 'sheet.comment'), self::at($replaced, 'sheet.hasPhoto')]);
        self::assertCount(1, self::column($replaced, 'inventory.sheets', 'id'));
        self::assertSame(1, self::getContainer()->get(NotificationRepository::class)->countUnread($this->association->id), 'A replaced draft does not notify the admins again.');
        $this->em->clear();
        $sheet = self::getContainer()->get(InventoryRepository::class)->get($this->association->id, new InventoryId($inventoryId))->sheets()[0];
        self::assertSame(self::PNG, stream_get_contents(self::getContainer()->get(PhotoStorage::class)->read((string) $sheet->photoPath)));
    }

    public function testASecondCallReplacesTheDraftThenValidatesIt(): void
    {
        $equipment = $this->pooled('M4');
        $inventoryId = $this->startInventory($equipment);
        $this->callTool($this->token, 'record_inventory_sheet', ['inventoryId' => $inventoryId, 'unitLabel' => 'M4', 'comment' => 'Vu au local.']);

        $result = $this->callTool($this->token, 'record_inventory_sheet', ['inventoryId' => $inventoryId, 'unitLabel' => 'M4', 'result' => 'missing', 'validate' => true]);

        self::assertSame(['validated', 'missing'], [self::at($result, 'sheet.status'), self::at($result, 'sheet.state')]);
        self::assertArrayNotHasKey('comment', (array) self::at($result, 'sheet'), 'The call without a comment removes the comment of the draft.');
        self::assertSame(EquipmentState::Missing, $this->reloaded($equipment)->unitByLabel('M4')->state);
    }

    public function testASecondCallOnAValidatedSheetIsRefused(): void
    {
        $equipment = $this->pooled('M4');
        $inventoryId = $this->startInventory($equipment);
        $this->callTool($this->token, 'record_inventory_sheet', ['inventoryId' => $inventoryId, 'unitLabel' => 'M4', 'result' => 'missing', 'validate' => true]);

        // No transition leads from missing to out of service, but the final sheet is the reason to give.
        self::assertSame('A validated sheet cannot change.', $this->callToolError($this->token, 'record_inventory_sheet', ['inventoryId' => $inventoryId, 'unitLabel' => 'M4', 'result' => 'out_of_service']));
        self::assertSame(EquipmentState::Missing, $this->reloaded($equipment)->unitByLabel('M4')->state);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[TestWith([ProcessingMode::Pooled, ['unitLabel' => 'M4', 'state' => 'missing'], 'A pooled equipment does not use "state". Use "result" instead.'])]
    #[TestWith([ProcessingMode::Pooled, ['unitLabel' => 'M4', 'quantity' => 1], 'A pooled equipment does not use "quantity". Use "result" instead.'])]
    #[TestWith([ProcessingMode::Pooled, ['unitLabel' => 'M4', 'unitId' => '01a2747d-32e3-7532-97f9-f4c0ddca6d92'], 'Give "unitId" or "unitLabel", not both.'])]
    #[TestWith([ProcessingMode::Pooled, ['result' => 'missing'], 'A pooled equipment needs the unitId or the unitLabel of the unit.'])]
    #[TestWith([ProcessingMode::Individual, ['unitLabel' => 'M4'], 'An individual equipment does not use "unitLabel". Use "result" or "state" instead.'])]
    #[TestWith([ProcessingMode::Individual, ['unitId' => '01a2747d-32e3-7532-97f9-f4c0ddca6d92'], 'An individual equipment does not use "unitId". Use "result" or "state" instead.'])]
    #[TestWith([ProcessingMode::Individual, ['quantity' => 1], 'An individual equipment does not use "quantity". Use "result" or "state" instead.'])]
    #[TestWith([ProcessingMode::Individual, ['result' => 'present', 'state' => 'missing'], 'Give "result" or "state", not both.'])]
    #[TestWith([ProcessingMode::Quantity, ['quantity' => 3, 'unitLabel' => 'M4'], 'A quantity equipment does not use "unitLabel". Use "quantity" instead.'])]
    #[TestWith([ProcessingMode::Quantity, ['quantity' => 3, 'result' => 'missing'], 'A quantity equipment does not use "result". Use "quantity" instead.'])]
    #[TestWith([ProcessingMode::Quantity, ['quantity' => 3, 'state' => 'missing'], 'A quantity equipment does not use "state". Use "quantity" instead.'])]
    #[TestWith([ProcessingMode::Quantity, [], 'A quantity equipment needs the counted "quantity".'])]
    public function testAnArgumentThatTheProcessingModeDoesNotUseIsRefused(ProcessingMode $processingMode, array $arguments, string $reason): void
    {
        $equipment = ProcessingMode::Pooled === $processingMode ? $this->pooled('M4') : $this->equipment($processingMode);
        $inventoryId = $this->startInventory($equipment);

        self::assertSame($reason, $this->callToolError($this->token, 'record_inventory_sheet', [...$arguments, 'inventoryId' => $inventoryId]));
        self::assertSame([], self::getContainer()->get(InventoryRepository::class)->get($this->association->id, new InventoryId($inventoryId))->sheets());
    }

    public function testAnArgumentThatAToolDoesNotHaveIsRefused(): void
    {
        $inventoryId = $this->startInventory($this->pooled('M4'));

        self::assertSame(
            'Unknown argument "status". Accepted: inventoryId, unitId, unitLabel, result, state, quantity, comment, photoBase64, validate.',
            $this->callToolError($this->token, 'record_inventory_sheet', ['inventoryId' => $inventoryId, 'unitLabel' => 'M4', 'status' => 'missing']),
        );
        self::assertSame('Unknown argument "page". This tool takes no argument.', $this->callToolError($this->token, 'list_categories', ['page' => 2]));
        self::assertStringStartsWith(
            'Unknown argument "rows.0.colour". Accepted: categoryId, name, ',
            $this->callToolError($this->token, 'import_equipment', ['rows' => [['categoryId' => '01a2747d-32e3-7532-97f9-f4c0ddca6d92', 'name' => 'Gilet', 'colour' => 'bleu']]]),
        );
    }

    public function testTheInventoryToolsGiveTheUrlWhereTheSessionIsClosed(): void
    {
        $equipment = $this->pooled('M4');
        $url = self::text($this->callTool($this->token, 'start_or_resume_inventory', ['equipmentId' => (string) $equipment->id]), 'inventory.url');
        $inventoryId = $this->startInventory($equipment);

        self::assertSame(\sprintf('http://localhost/club-de-voile/materiel/%s/inventaires/%s', $equipment->id, $inventoryId), $url);
        $draft = $this->callTool($this->token, 'record_inventory_sheet', ['inventoryId' => $inventoryId, 'unitLabel' => 'M4']);
        self::assertSame($url, self::at($draft, 'inventory.url'));
        $validated = $this->callTool($this->token, 'validate_inventory_sheet', ['inventoryId' => $inventoryId, 'sheetId' => self::text($draft, 'sheet.id')]);
        self::assertSame($url, self::at($validated, 'inventory.url'));
    }

    private function startInventory(Equipment $equipment): string
    {
        return self::text($this->callTool($this->token, 'start_or_resume_inventory', ['equipmentId' => (string) $equipment->id]), 'inventory.inventoryId');
    }

    private function pooled(string ...$labels): Equipment
    {
        return $this->equipment(ProcessingMode::Pooled, ['unitLabels' => $labels]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function equipment(ProcessingMode $processingMode, array $attributes = []): Equipment
    {
        return EquipmentFactory::createOne([...$attributes, 'category' => CategoryFactory::createOne(['association' => $this->association, 'processingMode' => $processingMode])]);
    }

    private function declareMissing(Equipment $equipment, string ...$labels): void
    {
        foreach ($labels as $label) {
            $equipment->applyUnitTransition(new StateMachine(), $equipment->unitByLabel($label)->id, EquipmentState::DECLARE_MISSING);
        }
        self::getContainer()->get(EquipmentRepository::class)->save($equipment);
    }

    private function reloaded(Equipment $equipment): Equipment
    {
        $this->em->clear();

        return self::getContainer()->get(EquipmentRepository::class)->get($this->association->id, $equipment->id);
    }
}
