<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Mcp;

use App\Application\AccessToken\IssuePersonalAccessToken;
use App\Application\UsageGuide\AttachUsageGuide;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\UsageGuideText;
use App\Domain\Repository\UsageGuideTextRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The tool that reads the text of a usage guide, called by a member (ADR 0037).
 */
final class McpUsageGuideToolTest extends WebTestCase
{
    use McpClientTrait;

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
        $member = UserFactory::createOne(['association' => $this->association]);
        $this->token = self::getContainer()->get(IssuePersonalAccessToken::class)($member, 'Chatbot', null)->secret;
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItReadsTheTextOfTheGuide(): void
    {
        $equipment = $this->equipment();
        self::assertFalse(self::at($this->callTool($this->token, 'get_equipment', ['equipmentId' => (string) $equipment->id]), 'hasUsageGuide'));

        $this->attach($equipment, 'src/Application/Demo/notice-minibus.pdf');
        self::assertTrue(self::at($this->callTool($this->token, 'get_equipment', ['equipmentId' => (string) $equipment->id]), 'hasUsageGuide'));
        $this->assertNoText($equipment, 'is not available');

        self::consumeQueuedMessages('async');

        $result = $this->read($equipment);
        self::assertSame('Minibus', self::at($result, 'equipmentName'));
        self::assertStringContainsString('Le réservoir contient 80 litres.', self::text($result, 'text'));
        self::assertFalse(self::at($result, 'truncated'));
    }

    public function testItSaysThatThereIsNoGuideOrNoReadableText(): void
    {
        $equipment = $this->equipment();
        $this->assertNoText($equipment, 'has no usage guide');

        $this->attach($equipment, 'tests/Fixtures/pdf/scanned.pdf');
        self::consumeQueuedMessages('async');

        $this->assertNoText($equipment, 'no readable text');
    }

    public function testItCutsALongTextAndSaysSo(): void
    {
        $equipment = $this->equipment();
        $equipment->attachUsageGuide('guide.pdf');
        $text = new UsageGuideText($equipment);
        $text->record(str_repeat('é', 50_001));
        self::getContainer()->get(UsageGuideTextRepository::class)->save($text);

        $result = $this->read($equipment);

        self::assertSame(str_repeat('é', 50_000), self::at($result, 'text'));
        self::assertTrue(self::at($result, 'truncated'));
        self::assertStringContainsString('50000 characters out of 50001', self::text($result, 'message'));
    }

    public function testItDoesNotReadTheGuideOfAnotherAssociation(): void
    {
        $other = EquipmentFactory::createOne();

        self::assertStringContainsString('not found', $this->callToolError($this->token, 'read_usage_guide', ['equipmentId' => (string) $other->id]));
    }

    private function assertNoText(Equipment $equipment, string $message): void
    {
        $result = $this->read($equipment);

        self::assertNull($result['text'] ?? null);
        self::assertStringContainsString($message, self::text($result, 'message'));
    }

    /**
     * @return array<mixed>
     */
    private function read(Equipment $equipment): array
    {
        return $this->callTool($this->token, 'read_usage_guide', ['equipmentId' => (string) $equipment->id]);
    }

    private function attach(Equipment $equipment, string $file): void
    {
        self::getContainer()->get(AttachUsageGuide::class)($this->association->id, $equipment->id, (string) file_get_contents(__DIR__.'/../../../../'.$file));
    }

    private function equipment(): Equipment
    {
        return EquipmentFactory::createOne([
            'name' => 'Minibus',
            'category' => CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Individual]),
        ]);
    }
}
