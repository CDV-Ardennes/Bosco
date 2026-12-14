<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Mercure;

use App\Domain\Service\LiveUpdatePublisher;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\InventorySheetId;
use App\Domain\ValueObject\Id\NotificationId;
use App\Infrastructure\Mercure\MercureLiveUpdatePublisher;
use App\Infrastructure\Mercure\Topics;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

#[CoversClass(MercureLiveUpdatePublisher::class)]
final class MercureLiveUpdatePublisherTest extends TestCase
{
    private const string ASSOCIATION = '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d';
    private const string INVENTORY = '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9e';
    private const string SHEET = '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9f';
    private const string BASE = 'https://bosco.example/associations/'.self::ASSOCIATION;

    public function testAChangeOfASheetIsAPrivateSignalOnTheSessionAndOnTheListOfSessions(): void
    {
        $update = $this->publishedUpdate(static fn (LiveUpdatePublisher $publisher) => $publisher->inventoryChanged(
            new AssociationId(self::ASSOCIATION),
            new InventoryId(self::INVENTORY),
            'inventory_sheet.changed',
            new InventorySheetId(self::SHEET),
        ));

        self::assertSame([self::BASE.'/inventories/'.self::INVENTORY, self::BASE.'/inventories'], $update->getTopics());
        self::assertTrue($update->isPrivate());
        self::assertSame(
            ['type' => 'inventory_sheet.changed', 'association' => self::ASSOCIATION, 'inventory' => self::INVENTORY, 'sheet' => self::SHEET],
            json_decode($update->getData(), true, flags: \JSON_THROW_ON_ERROR),
        );
    }

    public function testAChangeOfTheNotificationsIsAPrivateSignalOnTheNotificationsOfTheAssociation(): void
    {
        $update = $this->publishedUpdate(static fn (LiveUpdatePublisher $publisher) => $publisher->notificationsChanged(
            new AssociationId(self::ASSOCIATION),
            LiveUpdatePublisher::NOTIFICATION_ALL_READ,
        ));

        self::assertSame([self::BASE.'/notifications'], $update->getTopics());
        self::assertTrue($update->isPrivate());
        self::assertSame(
            ['type' => 'notification.all_read', 'association' => self::ASSOCIATION],
            json_decode($update->getData(), true, flags: \JSON_THROW_ON_ERROR),
        );
    }

    public function testAFailureIsLoggedWithoutTheExceptionAndNeverThrown(): void
    {
        $hub = self::createStub(HubInterface::class);
        $hub->method('publish')->willThrowException(new \RuntimeException('Failed to send an update.'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with(self::anything(), self::callback(static fn (array $context): bool => !isset($context['exception'])
            && 'notification.created' === $context['type']
            && 'RuntimeException: Failed to send an update.' === $context['error']));

        new MercureLiveUpdatePublisher($hub, new Topics('https://bosco.example'), $logger)
            ->notificationsChanged(new AssociationId(self::ASSOCIATION), LiveUpdatePublisher::NOTIFICATION_CREATED, NotificationId::create());
    }

    /**
     * @param \Closure(LiveUpdatePublisher): void $publish
     */
    private function publishedUpdate(\Closure $publish): Update
    {
        $updates = [];
        $hub = $this->createMock(HubInterface::class);
        $hub->expects($this->once())->method('publish')->willReturnCallback(static function (Update $update) use (&$updates): string {
            $updates[] = $update;

            return 'urn:uuid:1';
        });

        $publish(new MercureLiveUpdatePublisher($hub, new Topics('https://bosco.example'), new NullLogger()));

        return $updates[0];
    }
}
