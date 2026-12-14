<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Exception\ChatException;
use App\Domain\Model\ChatActionStatus;
use App\Domain\Model\ChatUsage;
use App\Domain\Model\Conversation;
use App\Domain\Repository\ChatUsageRepository;
use App\Domain\Repository\ConversationRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Infrastructure\Repository\DoctrineChatUsageRepository;
use App\Infrastructure\Repository\DoctrineConversationRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(DoctrineConversationRepository::class)]
#[CoversClass(DoctrineChatUsageRepository::class)]
final class DoctrineChatRepositoriesTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private ConversationRepository $conversationRepository;
    private ChatUsageRepository $chatUsageRepository;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->conversationRepository = self::getContainer()->get(ConversationRepository::class);
        $this->chatUsageRepository = self::getContainer()->get(ChatUsageRepository::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItRoundTripsAConversationWithItsMessagesInOrder(): void
    {
        $user = UserFactory::createOne();
        $conversation = Conversation::start($user);
        $conversation->ask('Signale la sangle de M4.', 'png');
        $conversation->addAnswer('Je prépare le signalement.', [['id' => 'call_1', 'name' => 'bosco_create_defect_report', 'arguments' => ['title' => 'Sangle']]]);
        $conversation->addToolResult('call_1', 'bosco_create_defect_report', ['title' => 'Sangle'], '', pending: true);
        $conversation->addAnswer('Confirmez le signalement.', [], 100, 20);
        $conversation->endTurn();
        $this->conversationRepository->save($conversation);
        $this->em->clear();

        \assert(null !== $user->association);
        $found = $this->conversationRepository->get($user->association->id, $user->id, $conversation->id);

        $messages = $found->messages();
        self::assertSame(['Signale la sangle de M4.', 'Je prépare le signalement.', Conversation::PENDING_ACTION_RESULT, 'Confirmez le signalement.'], array_map(static fn ($message): string => $message->content, $messages));
        self::assertSame([['id' => 'call_1', 'name' => 'bosco_create_defect_report', 'arguments' => ['title' => 'Sangle']]], $messages[1]->toolCalls);
        self::assertSame(['call_1', ['title' => 'Sangle'], ChatActionStatus::Pending], [$messages[2]->toolCallId, $messages[2]->toolArguments, $messages[2]->actionStatus]);
        self::assertNotNull($messages[0]->photoPath);
        self::assertSame([100, 20], [$messages[3]->inputTokens, $messages[3]->outputTokens]);
    }

    public function testAConversationIsReadByItsUserOnly(): void
    {
        $user = UserFactory::createOne();
        $colleague = UserFactory::createOne(['association' => $user->association]);
        $conversation = Conversation::start($user);
        $conversation->ask('Bonjour');
        $this->conversationRepository->save($conversation);
        \assert(null !== $user->association);

        self::assertSame([$conversation], $this->conversationRepository->listByUser($user->association->id, $user->id, 10));
        self::assertSame([], $this->conversationRepository->listByUser($user->association->id, $colleague->id, 10));

        $this->expectExceptionCode(ChatException::NOT_FOUND);
        $this->conversationRepository->get($user->association->id, $colleague->id, $conversation->id);
    }

    public function testTheUsageOfADeletedConversationStillCounts(): void
    {
        $user = UserFactory::createOne();
        $other = UserFactory::createOne();
        $conversation = Conversation::start($user);
        $conversation->ask('Bonjour');
        $this->conversationRepository->save($conversation);
        $this->chatUsageRepository->save(ChatUsage::record($conversation, 'fake', 1000, 200));
        $this->chatUsageRepository->save(ChatUsage::record($conversation, 'fake', 300, 50));
        $otherConversation = Conversation::start($other);
        $otherConversation->ask('Bonjour');
        $this->conversationRepository->save($otherConversation);
        $this->chatUsageRepository->save(ChatUsage::record($otherConversation, 'fake', 10, 1));

        $this->conversationRepository->delete($conversation);
        $this->em->clear();

        \assert(null !== $user->association && null !== $other->association);
        self::assertSame(1550, $this->chatUsageRepository->totalForAssociation($user->association->id));
        self::assertSame(0, $this->chatUsageRepository->totalForAssociation(AssociationFactory::createOne()->id));
        $totals = $this->chatUsageRepository->totalsByAssociation();
        self::assertSame(1550, $totals[(string) $user->association->id]);
        self::assertSame(11, $totals[(string) $other->association->id]);
    }
}
