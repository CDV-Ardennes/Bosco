<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Mercure;

use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Infrastructure\Mercure\Topics;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Topics::class)]
final class TopicsTest extends TestCase
{
    private const string ASSOCIATION = '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9d';
    private const string INVENTORY = '0199c7a2-3f4e-7a1b-9c2d-4e5f6a7b8c9e';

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
    }

    public function testAMemberMayReadTheSessionsOfTheAssociation(): void
    {
        self::assertSame([
            'exact' => ['https://bosco.example/associations/'.self::ASSOCIATION.'/inventories'],
            'urlpattern' => ['https://bosco.example/associations/'.self::ASSOCIATION.'/inventories/:id'],
        ], new Topics('https://bosco.example')->grants(new AssociationId(self::ASSOCIATION), admin: false));
    }

    public function testAnAdminMayReadTheNotificationsToo(): void
    {
        self::assertSame([
            'exact' => [
                'https://bosco.example/associations/'.self::ASSOCIATION.'/inventories',
                'https://bosco.example/associations/'.self::ASSOCIATION.'/notifications',
            ],
            'urlpattern' => ['https://bosco.example/associations/'.self::ASSOCIATION.'/inventories/:id'],
        ], new Topics('https://bosco.example')->grants(new AssociationId(self::ASSOCIATION), admin: true));
    }
}
