<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Mercure;

use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\UserId;
use App\Infrastructure\Mercure\Topics;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Topics::class)]
final class TopicsTest extends TestCase
{
    private const string ASSOCIATION = '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d';
    private const string INVENTORY = '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9e';
    private const string USER = '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9f';

    public function testTheTopicsContainTheIdsUnderTheDefaultUri(): void
    {
        $topics = new Topics('https://bosco.example/');
        $associationId = new AssociationId(self::ASSOCIATION);

        self::assertSame('https://bosco.example/associations/'.self::ASSOCIATION.'/inventories', $topics->inventories($associationId));
        self::assertSame(
            'https://bosco.example/associations/'.self::ASSOCIATION.'/inventories/'.self::INVENTORY,
            $topics->inventory($associationId, new InventoryId(self::INVENTORY)),
        );
        self::assertSame('https://bosco.example/associations/'.self::ASSOCIATION.'/notifications', $topics->notifications($associationId));
        self::assertSame(
            'https://bosco.example/associations/'.self::ASSOCIATION.'/users/'.self::USER.'/chat',
            $topics->chat($associationId, new UserId(self::USER)),
        );
    }

    public function testAMemberMayReadTheSessionsOfTheAssociationAndTheirOwnChat(): void
    {
        self::assertSame([
            'exact' => [
                'https://bosco.example/associations/'.self::ASSOCIATION.'/inventories',
                'https://bosco.example/associations/'.self::ASSOCIATION.'/users/'.self::USER.'/chat',
            ],
            'urlpattern' => ['https://bosco.example/associations/'.self::ASSOCIATION.'/inventories/:id'],
        ], new Topics('https://bosco.example')->grants(new AssociationId(self::ASSOCIATION), new UserId(self::USER), admin: false, chat: true));
    }

    public function testAnAdminMayReadTheNotificationsToo(): void
    {
        self::assertSame([
            'exact' => [
                'https://bosco.example/associations/'.self::ASSOCIATION.'/inventories',
                'https://bosco.example/associations/'.self::ASSOCIATION.'/users/'.self::USER.'/chat',
                'https://bosco.example/associations/'.self::ASSOCIATION.'/notifications',
            ],
            'urlpattern' => ['https://bosco.example/associations/'.self::ASSOCIATION.'/inventories/:id'],
        ], new Topics('https://bosco.example')->grants(new AssociationId(self::ASSOCIATION), new UserId(self::USER), admin: true, chat: true));
    }

    public function testAnImpersonatorMayNotReadTheChat(): void
    {
        self::assertSame(
            ['https://bosco.example/associations/'.self::ASSOCIATION.'/inventories'],
            new Topics('https://bosco.example')->grants(new AssociationId(self::ASSOCIATION), new UserId(self::USER), admin: false, chat: false)['exact'],
        );
    }
}
