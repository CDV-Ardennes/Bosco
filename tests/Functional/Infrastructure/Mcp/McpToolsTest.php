<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Mcp;

use App\Application\AccessToken\IssuePersonalAccessToken;
use App\Application\Inventory\ImportEquipment;
use App\Domain\Model\Association;
use App\Domain\Model\AttributeType;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Repository\NotificationRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Id\DefectReportId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\StorageLocationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The tools and the prompts of the MCP server, called with a personal access token (ADR 0021).
 */
final class McpToolsTest extends WebTestCase
{
    use McpClientTrait;

    private const string PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0\x1f\x15\xc4\x89\0\0\0\rIDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\0\0\0\0IEND\xaeB`\x82";
    private const array MEMBER_TOOLS = ['create_defect_report', 'get_equipment', 'list_categories', 'list_equipment', 'list_locations', 'read_usage_guide'];
    private const array ADMIN_TOOLS = ['add_category_attributes', 'apply_equipment_transition', 'create_category', 'import_equipment', 'list_maintenance', 'plan_maintenance_operation', 'record_inventory_sheet', 'record_maintenance', 'set_equipment_attributes', 'start_or_resume_inventory', 'validate_inventory_sheet'];

    private EntityManagerInterface $em;
    private Association $association;
    private User $member;
    private User $admin;
    private string $memberToken;
    private string $adminToken;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $this->member = UserFactory::createOne(['association' => $this->association, 'firstName' => 'Jane', 'lastName' => 'Doe']);
        $this->admin = UserFactory::new()->associationAdmin()->create(['association' => $this->association, 'firstName' => 'Léa', 'lastName' => 'Martin']);
        $issue = self::getContainer()->get(IssuePersonalAccessToken::class);
        $this->memberToken = $issue($this->member, 'Chatbot', null)->secret;
        $this->adminToken = $issue($this->admin, 'Chatbot', null)->secret;
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testAMemberSeesTheReadToolsAndTheDefectReportOnly(): void
    {
        $tools = self::column($this->mcp($this->memberToken, 'tools/list'), 'result.tools', 'name');
        sort($tools);

        self::assertSame(self::MEMBER_TOOLS, $tools);
    }

    public function testAnAdminSeesEveryTool(): void
    {
        $tools = self::column($this->mcp($this->adminToken, 'tools/list'), 'result.tools', 'name');
        sort($tools);

        $expected = [...self::ADMIN_TOOLS, ...self::MEMBER_TOOLS];
        sort($expected);
        self::assertSame($expected, $tools);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[TestWith(['create_category', ['name' => 'Combinaisons', 'processingMode' => 'pooled']])]
    #[TestWith(['import_equipment', ['rows' => [['categoryId' => '01a2747d-32e3-7532-97f9-f4c0ddca6d92', 'name' => 'Gilets']]]])]
    #[TestWith(['apply_equipment_transition', ['equipmentId' => '01a2747d-32e3-7532-97f9-f4c0ddca6d92', 'transition' => 'send_to_maintenance']])]
    #[TestWith(['start_or_resume_inventory', ['equipmentId' => '01a2747d-32e3-7532-97f9-f4c0ddca6d92']])]
    #[TestWith(['record_inventory_sheet', ['inventoryId' => '01a2747d-32e3-7532-97f9-f4c0ddca6d92']])]
    #[TestWith(['validate_inventory_sheet', ['inventoryId' => '01a2747d-32e3-7532-97f9-f4c0ddca6d92', 'sheetId' => '01a2747d-32e3-7532-97f9-f4c0ddca6d93']])]
    #[TestWith(['list_maintenance', []])]
    #[TestWith(['plan_maintenance_operation', ['equipmentId' => '01a2747d-32e3-7532-97f9-f4c0ddca6d92', 'name' => 'Bougies', 'date' => '2026-12-20']])]
    #[TestWith(['record_maintenance', ['equipmentId' => '01a2747d-32e3-7532-97f9-f4c0ddca6d92', 'date' => '2026-12-10', 'extraOperations' => [['name' => 'Bougies']]]])]
    #[TestWith(['set_equipment_attributes', ['equipmentId' => '01a2747d-32e3-7532-97f9-f4c0ddca6d92', 'values' => [['name' => 'Marque', 'value' => 'Mercury']]]])]
    public function testAMemberIsDeniedTheAdminTools(string $tool, array $arguments): void
    {
        self::assertSame('Access Denied.', $this->callToolError($this->memberToken, $tool, $arguments));
    }

    public function testTheToolsReadTheAssociationOfTheTokenOnly(): void
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'name' => 'Gilets', 'processingMode' => ProcessingMode::Pooled]);
        EquipmentFactory::createOne(['category' => $category, 'name' => 'Gilets M', 'unitLabels' => ['M4']]);
        $otherCategory = CategoryFactory::createOne(['name' => 'Raquettes', 'processingMode' => ProcessingMode::Quantity]);
        $other = EquipmentFactory::createOne(['category' => $otherCategory, 'name' => 'Raquettes']);

        $categories = $this->callTool($this->memberToken, 'list_categories');
        self::assertSame(['Gilets'], self::column($categories, 'categories', 'name'));
        self::assertSame(['pooled'], self::column($categories, 'categories', 'processingMode'));

        $list = $this->callTool($this->memberToken, 'list_equipment', ['query' => 'm4']);
        self::assertSame(1, self::at($list, 'total'));
        self::assertSame('Gilets M', self::at($list, 'equipment.0.name'));
        self::assertSame(['in_service' => 1], self::at($list, 'equipment.0.unitsByState'));

        self::assertStringContainsString('not found', $this->callToolError($this->memberToken, 'get_equipment', ['equipmentId' => (string) $other->id]));
        self::assertStringContainsString('not found', $this->callToolError($this->adminToken, 'start_or_resume_inventory', ['equipmentId' => (string) $other->id]));
    }

    public function testGetEquipmentReturnsTheUnitsAndTheInventoryInProgress(): void
    {
        $equipment = $this->pooled('M4', 'M5');
        $inventoryId = self::at($this->callTool($this->adminToken, 'start_or_resume_inventory', ['equipmentId' => (string) $equipment->id]), 'inventory.inventoryId');

        $result = $this->callTool($this->memberToken, 'get_equipment', ['equipmentId' => (string) $equipment->id]);

        self::assertSame('Gilets M', self::at($result, 'equipment.name'));
        self::assertSame(['M4', 'M5'], self::column($result, 'units', 'label'));
        self::assertSame(['in_service', 'in_service'], self::column($result, 'units', 'state'));
        self::assertSame($inventoryId, self::at($result, 'inventoryInProgressId'));
    }

    public function testGetEquipmentReturnsThePrices(): void
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]);
        $equipment = EquipmentFactory::createOne([
            'category' => $category,
            'unitLabels' => ['1'],
            'priceAtArrival' => 750_000,
            'yearlyDecrease' => '8,5',
            'estimatedReplacementPrice' => 1_050_000,
        ]);
        $equipment->addUnit('2', EquipmentState::InService, 500_000);
        self::getContainer()->get(EquipmentRepository::class)->save($equipment);

        $result = $this->callTool($this->memberToken, 'get_equipment', ['equipmentId' => (string) $equipment->id]);

        self::assertSame(750_000, self::at($result, 'priceAtArrival'));
        self::assertSame(8.5, self::at($result, 'yearlyDecrease'));
        self::assertSame(1_050_000, self::at($result, 'estimatedReplacementPrice'));
        self::assertSame([null, 500_000], self::column($result, 'units', 'priceAtArrival'));
    }

    public function testAMemberReportsADefectOnAUnitWithAPhoto(): void
    {
        $equipment = $this->pooled('M4', 'M5');

        $result = $this->callTool($this->memberToken, 'create_defect_report', [
            'equipmentId' => (string) $equipment->id,
            'unitLabel' => 'm4',
            'title' => 'Sangle déchirée',
            'description' => 'La sangle de l’épaule gauche est déchirée.',
            'photoBase64' => base64_encode(self::PNG),
        ]);

        self::assertSame(['pending', 'M4', true], [self::at($result, 'status'), self::at($result, 'unitLabel'), self::at($result, 'hasPhoto')]);
        $report = self::getContainer()->get(DefectReportRepository::class)->get($this->association->id, new DefectReportId(self::text($result, 'defectReportId')));
        self::assertSame(['Jane', 'Doe', $this->member->email->value], [$report->reporterFirstName, $report->reporterLastName, $report->reporterEmail->value]);
        \assert(null !== $report->photoPath);
        self::assertSame(self::PNG, stream_get_contents(self::getContainer()->get(PhotoStorage::class)->read($report->photoPath)));
        self::assertSame(1, self::getContainer()->get(NotificationRepository::class)->countUnread($this->association->id));
        self::assertSame([['defect_report.created', (string) $this->member->id]], $this->auditEntries('defect_report'));
    }

    public function testAPhotoThatIsNotAnImageIsRefused(): void
    {
        $equipment = $this->pooled('M4');

        $error = $this->callToolError($this->memberToken, 'create_defect_report', [
            'equipmentId' => (string) $equipment->id,
            'title' => 'Sangle déchirée',
            'description' => 'Déchirée.',
            'photoBase64' => base64_encode('not an image'),
        ]);

        self::assertStringStartsWith('The photo is refused', $error);
        self::assertSame(0, self::getContainer()->get(NotificationRepository::class)->countUnread($this->association->id));
    }

    public function testAnAdminCreatesACategory(): void
    {
        $result = $this->callTool($this->adminToken, 'create_category', ['name' => ' Combinaisons ', 'processingMode' => 'pooled', 'description' => 'Shorty et intégrales']);

        self::assertSame(['Combinaisons', 'pooled', 'Shorty et intégrales'], [self::at($result, 'category.name'), self::at($result, 'category.processingMode'), self::at($result, 'category.description')]);
        self::assertSame(['Combinaisons'], self::column($this->callTool($this->memberToken, 'list_categories'), 'categories', 'name'));

        self::assertSame(
            'The association already has a category named "combinaisons".',
            $this->callToolError($this->adminToken, 'create_category', ['name' => 'combinaisons', 'processingMode' => 'quantity']),
        );
    }

    public function testAnAdminCreatesACategoryWithAttributes(): void
    {
        $result = $this->callTool($this->adminToken, 'create_category', ['name' => 'Combinaisons', 'processingMode' => 'pooled', 'attributes' => [
            ['name' => 'Couleur', 'type' => 'text'],
            ['name' => 'Longueur', 'type' => 'number'],
        ]]);

        self::assertSame([['Couleur', 'text'], ['Longueur', 'number']], self::pairs(self::at($result, 'category.attributes'), 'type'));
        self::assertSame('The category already has an attribute named "couleur".', $this->callToolError($this->adminToken, 'create_category', ['name' => 'Gilets', 'processingMode' => 'pooled', 'attributes' => [
            ['name' => 'Couleur', 'type' => 'text'],
            ['name' => 'couleur', 'type' => 'text'],
        ]]));
    }

    public function testAnAdminAddsAttributesToACategory(): void
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'name' => 'Combinaisons', 'processingMode' => ProcessingMode::Pooled, 'attributes' => ['Couleur' => AttributeType::Text]]);
        $wetsuits = EquipmentFactory::createOne(['category' => $category, 'name' => 'Shorty', 'unitLabels' => ['XS1'], 'attributeValues' => ['Couleur' => 'noir']]);

        $result = $this->callTool($this->adminToken, 'add_category_attributes', ['categoryId' => (string) $category->id, 'attributes' => [
            ['name' => 'Taille', 'type' => 'text'],
            ['name' => 'Vérifiée le', 'type' => 'date'],
        ]]);

        self::assertSame([['Couleur', 'text'], ['Taille', 'text'], ['Vérifiée le', 'date']], self::pairs(self::at($result, 'category.attributes'), 'type'));
        self::assertContains(['category.changed', (string) $this->admin->id], $this->auditEntries('category'));
        self::assertSame([['Couleur', 'noir']], self::pairs(self::at($this->callTool($this->memberToken, 'get_equipment', ['equipmentId' => (string) $wetsuits->id]), 'attributes')));

        self::assertStringContainsString('already has an attribute named "Taille"', $this->callToolError($this->adminToken, 'add_category_attributes', ['categoryId' => (string) $category->id, 'attributes' => [['name' => 'Taille', 'type' => 'number']]]));
        self::assertSame('Give at least one attribute.', $this->callToolError($this->adminToken, 'add_category_attributes', ['categoryId' => (string) $category->id, 'attributes' => []]));
    }

    public function testAddingAttributesToACategoryOfAnotherAssociationFails(): void
    {
        $other = CategoryFactory::createOne(['processingMode' => ProcessingMode::Pooled]);

        self::assertStringContainsString('not found', $this->callToolError($this->adminToken, 'add_category_attributes', ['categoryId' => (string) $other->id, 'attributes' => [['name' => 'Taille', 'type' => 'text']]]));
        self::assertSame([], $this->em->getRepository(Category::class)->find($other->id)?->attributes);
    }

    public function testAnImportFillsTheAttributeValues(): void
    {
        $wetsuits = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled, 'attributes' => ['Couleur' => AttributeType::Text, 'Taille' => AttributeType::Text, 'Vérifiée le' => AttributeType::Date]]);
        $boats = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Individual, 'attributes' => ['Longueur' => AttributeType::Number]]);
        $rows = [
            ['categoryId' => (string) $wetsuits->id, 'name' => 'Shorty Tribord', 'units' => [
                ['label' => 'XS1', 'attributes' => ['Couleur' => 'noir/rouge', 'Taille' => 'XS', 'Vérifiée le' => '2025']],
                ['label' => 'S1', 'notes' => 'BON', 'attributes' => ['Couleur' => 'noir/rouge', 'Taille' => 'S']],
            ]],
            ['categoryId' => (string) $boats->id, 'name' => 'Laser', 'attributes' => ['Longueur' => 4.2]],
        ];

        $result = $this->callTool($this->adminToken, 'import_equipment', ['rows' => $rows]);

        self::assertSame([true, []], [self::at($result, 'saved'), self::at($result, 'errors')]);
        self::assertSame(
            [[0], ['XS1'], ['Vérifiée le'], ['2025']],
            [self::column($result, 'valuesInNotes', 'row'), self::column($result, 'valuesInNotes', 'unitLabel'), self::column($result, 'valuesInNotes', 'name'), self::column($result, 'valuesInNotes', 'value')],
        );
        $shorty = $this->callTool($this->memberToken, 'get_equipment', ['equipmentId' => self::at($result, 'equipment.0.id')]);
        self::assertSame([['Couleur', 'noir/rouge']], self::pairs(self::at($shorty, 'attributes')));
        self::assertSame([[['Taille', 'S']], [['Taille', 'XS']]], array_map(self::pairs(...), self::column($shorty, 'units', 'attributes')));
        self::assertSame(['BON', 'Vérifiée le : 2025'], self::column($shorty, 'units', 'notes'));
        /** @var list<string> $codes */
        $codes = $this->em->getConnection()->fetchFirstColumn('SELECT short_code FROM equipment_unit WHERE equipment_id = ?', [self::at($result, 'equipment.0.id')]);
        self::assertCount(2, array_unique($codes), 'Each imported unit gets its own short code (ADR 0029).');
        $laser = $this->callTool($this->memberToken, 'get_equipment', ['equipmentId' => self::at($result, 'equipment.1.id')]);
        self::assertSame([['Longueur', 4.2]], self::pairs(self::at($laser, 'attributes')));

        $error = $this->callTool($this->adminToken, 'import_equipment', ['rows' => [['categoryId' => (string) $boats->id, 'name' => 'Optimist', 'attributes' => ['Couleur' => 'blanc']]]]);
        self::assertSame(['The category has no attribute named "Couleur". Its attributes: Longueur.'], self::column($error, 'errors', 'message'));
    }

    public function testTheImportToolTakesTheAttributesAsAMapByName(): void
    {
        $tools = $this->mcp($this->adminToken, 'tools/list');
        $import = array_search('import_equipment', self::column($tools, 'result.tools', 'name'), true);
        $row = 'result.tools.'.$import.'.inputSchema.properties.rows.items.properties';

        self::assertSame(['string', 'number', 'boolean', 'null'], self::at($tools, $row.'.attributes.additionalProperties.type'));
        self::assertSame(['string', 'number', 'boolean', 'null'], self::at($tools, $row.'.units.items.properties.attributes.additionalProperties.type'));
    }

    public function testAnAdminImportsEquipmentWithUnitsInAnyInitialState(): void
    {
        $pooled = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]);
        $quantity = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Quantity]);
        $rows = [
            ['categoryId' => (string) $pooled->id, 'name' => 'Shorty Tribord bleu', 'notes' => 'bleu, shorty', 'units' => [
                ['label' => 'S1', 'notes' => 'Taille S. À SURVEILLER : grignoté sur abdomen'],
                ['label' => 'EFV8', 'state' => 'missing', 'notes' => 'MANQUANT 2021, 2022', 'priceAtArrival' => 4_000],
                ['label' => 'M2', 'state' => 'out_of_service', 'statusComment' => 'Fermeture cassée'],
            ]],
            ['categoryId' => (string) $quantity->id, 'name' => 'Verres', 'quantity' => 24, 'state' => 'planned'],
        ];

        $result = $this->callTool($this->adminToken, 'import_equipment', ['rows' => $rows]);

        self::assertSame([true, []], [self::at($result, 'saved'), self::at($result, 'errors')]);
        self::assertSame(['Shorty Tribord bleu', 'Verres'], $this->equipmentNames());
        self::assertSame(3, self::at($result, 'equipment.0.unitCount'));
        self::assertContains(['equipment.created', (string) $this->admin->id], $this->auditEntries('equipment'));

        $shorty = $this->callTool($this->memberToken, 'get_equipment', ['equipmentId' => self::at($result, 'equipment.0.id')]);
        self::assertSame(['EFV8', 'M2', 'S1'], self::column($shorty, 'units', 'label'));
        self::assertSame(['missing', 'out_of_service', 'in_service'], self::column($shorty, 'units', 'state'));
        self::assertSame(['MANQUANT 2021, 2022', null, 'Taille S. À SURVEILLER : grignoté sur abdomen'], self::column($shorty, 'units', 'notes'));
        self::assertSame([null, 'Fermeture cassée', null], self::column($shorty, 'units', 'statusComment'));
        self::assertSame([4_000, null, null], self::column($shorty, 'units', 'priceAtArrival'));
    }

    public function testAnImportWithAnErrorSavesNothing(): void
    {
        $quantity = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Quantity]);

        $result = $this->callTool($this->adminToken, 'import_equipment', ['rows' => [
            ['categoryId' => (string) $quantity->id, 'name' => 'Verres', 'quantity' => 24],
            ['categoryId' => (string) $quantity->id, 'name' => 'Assiettes'],
        ]]);

        self::assertFalse(self::at($result, 'saved'));
        self::assertSame([1], self::column($result, 'errors', 'row'));
        self::assertSame([], $this->equipmentNames());
    }

    public function testTheToolsReadTheLocations(): void
    {
        $shed = StorageLocationFactory::createOne(['association' => $this->association, 'name' => 'Hangar']);
        $trailer = StorageLocationFactory::createOne(['association' => $this->association, 'name' => 'Remorque']);
        $other = StorageLocationFactory::createOne(['name' => 'Local']);
        $category = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]);
        $vests = EquipmentFactory::createOne([
            'category' => $category,
            'name' => 'Gilets M',
            'storageLocation' => $shed,
            'locationDetail' => 'Rack 01',
            'unitLabels' => ['M1', 'M2', 'M3'],
            'unitLocations' => ['M2' => $trailer],
            'unitLocationDetails' => ['M3' => 'Rack 02'],
        ]);
        EquipmentFactory::createOne(['category' => $category, 'name' => 'Gilets L', 'storageLocation' => $shed]);

        $locations = $this->callTool($this->memberToken, 'list_locations');
        self::assertSame([(string) $shed->id, (string) $trailer->id], self::column($locations, 'locations', 'id'));
        self::assertSame(['Hangar', 'Remorque'], self::column($locations, 'locations', 'name'));
        self::assertSame([2, 1], self::column($locations, 'locations', 'equipmentCount'));

        $list = $this->callTool($this->memberToken, 'list_equipment', ['locationId' => (string) $trailer->id]);
        self::assertSame(['Gilets M'], self::column($list, 'equipment', 'name'));
        self::assertSame(['Hangar'], self::column($list, 'equipment', 'location'));
        self::assertSame(0, self::at($this->callTool($this->memberToken, 'list_equipment', ['locationId' => (string) $other->id]), 'total'));

        $result = $this->callTool($this->memberToken, 'get_equipment', ['equipmentId' => (string) $vests->id]);
        self::assertSame(['Hangar', 'Rack 01'], [self::at($result, 'equipment.location'), self::at($result, 'equipment.locationDetail')]);
        self::assertSame(['Hangar', 'Remorque', 'Hangar'], self::column($result, 'units', 'location'));
        self::assertSame(['Rack 01', null, 'Rack 02'], self::column($result, 'units', 'locationDetail'));
    }

    public function testAnImportCreatesTheMissingLocations(): void
    {
        $shed = StorageLocationFactory::createOne(['association' => $this->association, 'name' => 'Hangar']);
        $quantity = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Quantity]);
        $pooled = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]);
        $rows = [
            ['categoryId' => (string) $quantity->id, 'name' => 'Bouées', 'quantity' => 6, 'location' => 'Remorque'],
            ['categoryId' => (string) $pooled->id, 'name' => 'Gilets', 'location' => 'HANGAR', 'locationDetail' => 'Rack 01', 'units' => [
                ['label' => 'M1'],
                ['label' => 'M2', 'location' => 'remorque', 'locationDetail' => 'Coffre'],
            ]],
        ];

        $refused = $this->callTool($this->adminToken, 'import_equipment', ['rows' => [...$rows, ['categoryId' => (string) $quantity->id, 'name' => 'Verres']]]);
        self::assertSame([false, []], [self::at($refused, 'saved'), self::at($refused, 'createdLocations')]);
        self::assertSame(['Hangar'], self::column($this->callTool($this->memberToken, 'list_locations'), 'locations', 'name'), 'An import with an error creates no location.');

        $result = $this->callTool($this->adminToken, 'import_equipment', ['rows' => $rows]);
        self::assertSame([true, ['Remorque']], [self::at($result, 'saved'), self::at($result, 'createdLocations')]);
        self::assertSame(['Remorque', 'Hangar'], self::column($result, 'equipment', 'location'));
        $locations = $this->callTool($this->memberToken, 'list_locations');
        self::assertSame(['Hangar', 'Remorque'], self::column($locations, 'locations', 'name'));
        self::assertSame((string) $shed->id, self::at($locations, 'locations.0.id'));
        self::assertContains(['storage_location.created', (string) $this->admin->id], $this->auditEntries('storage_location'));

        $vests = $this->callTool($this->memberToken, 'get_equipment', ['equipmentId' => self::at($result, 'equipment.1.id')]);
        self::assertSame(['Hangar', 'Remorque'], self::column($vests, 'units', 'location'));
        self::assertSame(['Rack 01', 'Coffre'], self::column($vests, 'units', 'locationDetail'));
    }

    public function testAnImportSetsThePrices(): void
    {
        $individual = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Individual]);

        $result = $this->callTool($this->adminToken, 'import_equipment', ['rows' => [
            ['categoryId' => (string) $individual->id, 'name' => 'Zodiac', 'priceAtArrival' => 650_000, 'yearlyDecrease' => 12.5, 'estimatedReplacementPrice' => 900_000],
            ['categoryId' => (string) $individual->id, 'name' => 'Bombard', 'yearlyDecrease' => 12],
            ['categoryId' => (string) $individual->id, 'name' => 'Laser', 'yearlyDecrease' => 12.345],
        ]]);

        self::assertFalse(self::at($result, 'saved'));
        self::assertSame([2], self::column($result, 'errors', 'row'));

        $result = $this->callTool($this->adminToken, 'import_equipment', ['rows' => [
            ['categoryId' => (string) $individual->id, 'name' => 'Zodiac', 'priceAtArrival' => 650_000, 'yearlyDecrease' => 12.5, 'estimatedReplacementPrice' => 900_000],
            ['categoryId' => (string) $individual->id, 'name' => 'Bombard', 'yearlyDecrease' => 12],
        ]]);

        self::assertTrue(self::at($result, 'saved'));
        $this->em->clear();
        [$bombard, $zodiac] = self::getContainer()->get(EquipmentRepository::class)->listByAssociation($this->association->id);
        self::assertSame([650_000, '12.50', 900_000], [$zodiac->priceAtArrival, $zodiac->yearlyDecrease?->value, $zodiac->estimatedReplacementPrice]);
        self::assertSame('12.00', $bombard->yearlyDecrease?->value);
    }

    public function testAnImportHasAMaximumNumberOfRows(): void
    {
        $quantity = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Quantity]);

        $error = $this->callToolError($this->adminToken, 'import_equipment', [
            'rows' => array_fill(0, ImportEquipment::MAX_ROWS + 1, ['categoryId' => (string) $quantity->id, 'name' => 'Verres', 'quantity' => 1]),
        ]);

        self::assertSame('An import needs between 1 and 250 rows.', $error);
    }

    public function testAnAdminRunsAnInventoryInConversation(): void
    {
        $equipment = $this->pooled('M4', 'M5');

        $inventory = self::at($this->callTool($this->adminToken, 'start_or_resume_inventory', ['equipmentId' => (string) $equipment->id]), 'inventory');
        self::assertIsArray($inventory);
        self::assertSame(['M4', 'M5'], self::column($inventory, 'remainingUnits', 'label'));
        self::assertSame(self::at($inventory, 'inventoryId'), self::at($this->callTool($this->adminToken, 'start_or_resume_inventory', ['equipmentId' => (string) $equipment->id]), 'inventory.inventoryId'));

        $result = $this->callTool($this->adminToken, 'record_inventory_sheet', [
            'inventoryId' => self::at($inventory, 'inventoryId'),
            'unitLabel' => 'M4',
            'result' => 'out_of_service',
            'comment' => 'Sangle déchirée.',
            'photoBase64' => base64_encode(self::PNG),
        ]);
        self::assertSame(['draft', 'M4', 'out_of_service', true], [self::at($result, 'sheet.status'), self::at($result, 'sheet.unitLabel'), self::at($result, 'sheet.state'), self::at($result, 'sheet.hasPhoto')]);
        self::assertSame(['M5'], self::column($result, 'inventory.remainingUnits', 'label'));
        self::assertSame(EquipmentState::InService, $this->reloaded($equipment)->unitByLabel('M4')->state, 'A draft changes nothing.');
        self::assertSame(1, self::getContainer()->get(NotificationRepository::class)->countUnread($this->association->id), 'A new draft notifies the admins.');

        self::assertStringContainsString('No unit with the label "M9"', $this->callToolError($this->adminToken, 'record_inventory_sheet', ['inventoryId' => self::at($inventory, 'inventoryId'), 'unitLabel' => 'M9']));
        self::assertSame('This item already has a sheet in the inventory.', $this->callToolError($this->adminToken, 'record_inventory_sheet', ['inventoryId' => self::at($inventory, 'inventoryId'), 'unitLabel' => 'M4']));

        $result = $this->callTool($this->adminToken, 'record_inventory_sheet', ['inventoryId' => self::at($inventory, 'inventoryId'), 'unitLabel' => 'm5', 'result' => 'out_of_service', 'validate' => true]);
        self::assertSame('validated', self::at($result, 'sheet.status'));
        self::assertSame([], self::at($result, 'inventory.remainingUnits'));
        self::assertTrue(self::at($result, 'inventory.complete'));
        self::assertSame(EquipmentState::OutOfService, $this->reloaded($equipment)->unitByLabel('M5')->state);

        $sheet = self::getContainer()->get(InventoryRepository::class)->get($this->association->id, new InventoryId(self::text($inventory, 'inventoryId')))->sheets()[0];
        \assert(null !== $sheet->photoPath);
        self::assertSame(self::PNG, stream_get_contents(self::getContainer()->get(PhotoStorage::class)->read($sheet->photoPath)));
        self::assertContains(['equipment_unit.changed', (string) $this->admin->id], $this->auditEntries('equipment_unit'));
    }

    public function testAnAdminValidatesADraftSheet(): void
    {
        $equipment = $this->pooled('M4', 'M5');
        $inventoryId = self::text($this->callTool($this->adminToken, 'start_or_resume_inventory', ['equipmentId' => (string) $equipment->id]), 'inventory.inventoryId');
        $draft = $this->callTool($this->adminToken, 'record_inventory_sheet', ['inventoryId' => $inventoryId, 'unitLabel' => 'M4', 'result' => 'out_of_service']);
        $sheetId = self::text($draft, 'sheet.id');

        $result = $this->callTool($this->adminToken, 'validate_inventory_sheet', ['inventoryId' => $inventoryId, 'sheetId' => $sheetId]);

        self::assertSame(['validated', 'M4', 'out_of_service'], [self::at($result, 'sheet.status'), self::at($result, 'sheet.unitLabel'), self::at($result, 'sheet.state')]);
        self::assertSame(['validated'], self::column($result, 'inventory.sheets', 'status'));
        self::assertSame('in_progress', self::at($result, 'inventory.status'), 'Validating a sheet does not close the session.');
        self::assertSame(['M5'], self::column($result, 'inventory.remainingUnits', 'label'));
        self::assertSame(EquipmentState::OutOfService, $this->reloaded($equipment)->unitByLabel('M4')->state);
        self::assertContains(['equipment_unit.changed', (string) $this->admin->id], $this->auditEntries('equipment_unit'));

        self::assertSame('A validated sheet cannot change.', $this->callToolError($this->adminToken, 'validate_inventory_sheet', ['inventoryId' => $inventoryId, 'sheetId' => $sheetId]));
    }

    public function testAnIndividualSheetRefusesAStateThatNoTransitionReaches(): void
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Individual]);
        $equipment = EquipmentFactory::createOne(['category' => $category, 'name' => 'Zodiac', 'state' => EquipmentState::Planned]);
        $inventoryId = self::at($this->callTool($this->adminToken, 'start_or_resume_inventory', ['equipmentId' => (string) $equipment->id]), 'inventory.inventoryId');

        $error = $this->callToolError($this->adminToken, 'record_inventory_sheet', ['inventoryId' => $inventoryId, 'state' => 'out_of_service']);

        self::assertSame('The state "out_of_service" cannot be reached from the current state "planned".', $error);
    }

    public function testAnAdminChangesTheStateOfAUnit(): void
    {
        $equipment = $this->pooled('M4', 'M5');
        $arguments = ['equipmentId' => (string) $equipment->id, 'transition' => 'send_to_maintenance'];

        $result = $this->callTool($this->adminToken, 'apply_equipment_transition', [...$arguments, 'unitLabel' => 'm4', 'statusComment' => 'Je resserre la vis de la barre.']);

        self::assertSame(['in_maintenance', 'in_service'], self::column($result, 'units', 'state'));
        self::assertSame(['Je resserre la vis de la barre.', null], self::column($result, 'units', 'statusComment'));
        self::assertSame(['Je resserre la vis de la barre.', null], self::column($this->callTool($this->memberToken, 'get_equipment', ['equipmentId' => (string) $equipment->id]), 'units', 'statusComment'));
        self::assertSame(['in_maintenance' => 1, 'in_service' => 1], self::at($result, 'equipment.unitsByState'));
        self::assertSame(EquipmentState::InMaintenance, $this->reloaded($equipment)->unitByLabel('M4')->state);
        self::assertContains(['equipment_unit.changed', (string) $this->admin->id], $this->auditEntries('equipment_unit'));

        $unitId = (string) $equipment->unitByLabel('M4')->id;
        self::assertStringContainsString('takes no status comment', $this->callToolError($this->adminToken, 'apply_equipment_transition', ['equipmentId' => (string) $equipment->id, 'transition' => 'return_to_service', 'unitId' => $unitId, 'statusComment' => 'Réparé.']));
        $result = $this->callTool($this->adminToken, 'apply_equipment_transition', ['equipmentId' => (string) $equipment->id, 'transition' => 'return_to_service', 'unitId' => $unitId]);
        self::assertSame(['in_service', 'in_service'], self::column($result, 'units', 'state'));
        self::assertSame([null, null], self::column($result, 'units', 'statusComment'));

        self::assertSame('A pooled equipment needs the unitId or the unitLabel of the unit.', $this->callToolError($this->adminToken, 'apply_equipment_transition', $arguments));
        self::assertStringContainsString('No unit with the label "M9"', $this->callToolError($this->adminToken, 'apply_equipment_transition', [...$arguments, 'unitLabel' => 'M9']));
    }

    public function testAnAdminChangesTheStateOfAnIndividualEquipment(): void
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Individual]);
        $equipment = EquipmentFactory::createOne(['category' => $category, 'name' => 'Zodiac', 'state' => EquipmentState::InService]);
        $arguments = ['equipmentId' => (string) $equipment->id, 'transition' => 'put_out_of_service'];

        $result = $this->callTool($this->adminToken, 'apply_equipment_transition', [...$arguments, 'statusComment' => 'Coque percée.']);

        self::assertSame('out_of_service', self::at($result, 'equipment.state'));
        self::assertSame('Coque percée.', self::at($result, 'equipment.statusComment'));
        self::assertSame(EquipmentState::OutOfService, $this->reloaded($equipment)->state);

        self::assertSame('The transition "put_out_of_service" is not allowed from the state "out_of_service".', $this->callToolError($this->adminToken, 'apply_equipment_transition', $arguments));
        self::assertSame('Only a pooled equipment has units. Leave out unitId and unitLabel.', $this->callToolError($this->adminToken, 'apply_equipment_transition', [...$arguments, 'unitLabel' => 'M4']));
        self::assertStringContainsString('Value must be one of the allowed values: "send_to_maintenance", "return_to_service", "put_out_of_service".', $this->callToolSchemaError($this->adminToken, 'apply_equipment_transition', [...$arguments, 'transition' => 'decommission']));
        self::assertSame(EquipmentState::OutOfService, $this->reloaded($equipment)->state);
    }

    public function testTheToolsReadTheAttributesAndTheirValues(): void
    {
        $category = CategoryFactory::createOne([
            'association' => $this->association,
            'name' => 'Dériveurs',
            'processingMode' => ProcessingMode::Pooled,
            'attributes' => ['Taille de voile' => AttributeType::Text, 'Lattes' => AttributeType::Number],
        ]);
        $lasers = EquipmentFactory::createOne([
            'category' => $category,
            'name' => 'Lasers XD régate',
            'unitLabels' => ['207653', '207665'],
            'attributeValues' => ['Taille de voile' => 'Radial'],
            'unitAttributeValues' => ['207653' => ['Taille de voile' => 'Standard']],
        ]);

        $categories = $this->callTool($this->memberToken, 'list_categories');
        self::assertSame([['Taille de voile', 'text'], ['Lattes', 'number']], self::pairs(self::at($categories, 'categories.0.attributes'), 'type'));

        $result = $this->callTool($this->memberToken, 'get_equipment', ['equipmentId' => (string) $lasers->id]);
        self::assertSame([['Taille de voile', 'Radial']], self::pairs(self::at($result, 'attributes')));
        self::assertSame([[['Taille de voile', 'Standard']], []], array_map(self::pairs(...), self::column($result, 'units', 'attributes')));

        self::assertSame(['Lasers XD régate'], self::column($this->callTool($this->memberToken, 'list_equipment', ['query' => 'standard']), 'equipment', 'name'));
    }

    public function testAnAdminSetsTheAttributeValuesOfAnEquipmentAndOfAUnit(): void
    {
        $category = CategoryFactory::createOne([
            'association' => $this->association,
            'name' => 'Dériveurs',
            'processingMode' => ProcessingMode::Pooled,
            'attributes' => ['Taille de voile' => AttributeType::Text, 'Lattes' => AttributeType::Number, 'Révision' => AttributeType::Date],
        ]);
        $lasers = EquipmentFactory::createOne(['category' => $category, 'name' => 'Lasers', 'unitLabels' => ['207653'], 'attributeValues' => ['Lattes' => 3]]);
        $arguments = ['equipmentId' => (string) $lasers->id];

        $result = $this->callTool($this->adminToken, 'set_equipment_attributes', [...$arguments, 'values' => [['name' => ' taille de voile ', 'value' => 'Radial'], ['name' => 'Révision', 'value' => '15/03/2026']]]);

        self::assertSame([['Taille de voile', 'Radial'], ['Lattes', 3], ['Révision', '2026-03-15']], self::pairs(self::at($result, 'attributes')));
        self::assertContains(['equipment.changed', (string) $this->admin->id], $this->auditEntries('equipment'));

        $result = $this->callTool($this->adminToken, 'set_equipment_attributes', [...$arguments, 'unitLabel' => '207653', 'values' => [['name' => 'Taille de voile', 'value' => 'Standard'], ['name' => 'Lattes', 'value' => 4]]]);
        self::assertSame([[['Taille de voile', 'Standard'], ['Lattes', 4]]], array_map(self::pairs(...), self::column($result, 'units', 'attributes')));

        $result = $this->callTool($this->adminToken, 'set_equipment_attributes', [...$arguments, 'values' => [['name' => 'Lattes', 'value' => null]]]);
        self::assertSame([['Taille de voile', 'Radial'], ['Révision', '2026-03-15']], self::pairs(self::at($result, 'attributes')));

        self::assertSame('The category has no attribute named "Couleur". Its attributes: Taille de voile, Lattes, Révision.', $this->callToolError($this->adminToken, 'set_equipment_attributes', [...$arguments, 'values' => [['name' => 'Couleur', 'value' => 'Rouge']]]));
        self::assertStringContainsString('Enter a number', $this->callToolError($this->adminToken, 'set_equipment_attributes', [...$arguments, 'values' => [['name' => 'Lattes', 'value' => 'beaucoup']]]));
        self::assertStringContainsString('No unit with the label "M9"', $this->callToolError($this->adminToken, 'set_equipment_attributes', [...$arguments, 'unitLabel' => 'M9', 'values' => [['name' => 'Lattes', 'value' => 2]]]));
    }

    public function testSettingAttributeValuesOfAnotherAssociationFails(): void
    {
        $other = EquipmentFactory::createOne(['category' => CategoryFactory::createOne(['processingMode' => ProcessingMode::Individual, 'attributes' => ['Marque' => AttributeType::Text]])]);

        self::assertStringContainsString('not found', $this->callToolError($this->adminToken, 'set_equipment_attributes', ['equipmentId' => (string) $other->id, 'values' => [['name' => 'Marque', 'value' => 'Mercury']]]));
    }

    public function testTheServerOffersThePromptsForPhotos(): void
    {
        $prompts = self::column($this->mcp($this->memberToken, 'prompts/list'), 'result.prompts', 'name');
        sort($prompts);
        self::assertSame(['inventory_from_photos', 'report_defect_from_photo'], $prompts);

        $result = $this->mcp($this->adminToken, 'prompts/get', ['name' => 'inventory_from_photos', 'arguments' => ['equipmentId' => 'abc-123']]);

        self::assertSame('user', self::at($result, 'result.messages.0.role'));
        self::assertStringContainsString('Run the inventory of the equipment "abc-123"', self::text($result, 'result.messages.0.content.text'));
    }

    /**
     * The name and the value (or another key) of each attribute of a list.
     *
     * @return list<array{mixed, mixed}>
     */
    private static function pairs(mixed $items, string $key = 'value'): array
    {
        self::assertIsArray($items);

        return array_values(array_map(static function (mixed $item) use ($key): array {
            self::assertIsArray($item);

            return [$item['name'] ?? null, $item[$key] ?? null];
        }, $items));
    }

    private function pooled(string ...$labels): Equipment
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'name' => 'Gilets', 'processingMode' => ProcessingMode::Pooled]);

        return EquipmentFactory::createOne(['category' => $category, 'name' => 'Gilets M', 'unitLabels' => $labels]);
    }

    private function reloaded(Equipment $equipment): Equipment
    {
        $this->em->clear();

        return self::getContainer()->get(EquipmentRepository::class)->get($this->association->id, $equipment->id);
    }

    /**
     * @return list<string>
     */
    private function equipmentNames(): array
    {
        $this->em->clear();

        return array_map(static fn (Equipment $equipment): string => $equipment->name, self::getContainer()->get(EquipmentRepository::class)->listByAssociation($this->association->id));
    }

    /**
     * @return list<array{string, ?string}> the action and the actor of the entries of this target type
     */
    private function auditEntries(string $targetType): array
    {
        /** @var list<array{action: string, actor_id: ?string}> $rows */
        $rows = $this->em->getConnection()->fetchAllAssociative('SELECT action, actor_id FROM audit_log WHERE association_id = ? AND target_type = ? ORDER BY occurred_at, id', [(string) $this->association->id, $targetType]);

        return array_map(static fn (array $row): array => [$row['action'], $row['actor_id']], $rows);
    }
}
