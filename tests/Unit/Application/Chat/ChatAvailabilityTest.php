<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Chat;

use App\Application\Chat\ChatAgent;
use App\Application\Chat\ChatAvailability;
use App\Application\Chat\ChatUnavailable;
use App\Application\Chat\ChatUnavailableReason;
use App\Domain\Model\Association;
use App\Domain\Repository\ChatUsageRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChatAvailability::class)]
#[CoversClass(ChatUnavailable::class)]
final class ChatAvailabilityTest extends TestCase
{
    public function testWithNoKeyTheChatbotIsOffForEveryone(): void
    {
        self::assertSame(ChatUnavailableReason::NotConfigured, self::availability(false, 0)->unavailableReason(self::association(5)));
    }

    public function testAQuotaOf0TurnsTheChatbotOff(): void
    {
        self::assertSame(ChatUnavailableReason::NoQuota, self::availability(true, 0)->unavailableReason(self::association(0)));
    }

    public function testTheChatbotRefusesMessagesWhenTheUsageReachesTheQuota(): void
    {
        $association = self::association(1);

        self::assertTrue(self::availability(true, 999_999)->isAvailable($association));
        self::assertSame(ChatUnavailableReason::QuotaReached, self::availability(true, 1_000_000)->unavailableReason($association));

        try {
            self::availability(true, 1_000_000)->assertAvailable($association);
            self::fail('The chatbot accepted a message over the quota.');
        } catch (ChatUnavailable $e) {
            self::assertSame(ChatUnavailableReason::QuotaReached, $e->reason);
        }
    }

    public function testARaisedQuotaAddsTokens(): void
    {
        $association = self::association(1);
        $association->changeChatTokenQuota(2);

        self::assertTrue(self::availability(true, 1_000_000)->isAvailable($association));
    }

    private static function availability(bool $configured, int $used): ChatAvailability
    {
        $chatAgent = self::createStub(ChatAgent::class);
        $chatAgent->method('isConfigured')->willReturn($configured);
        $chatUsageRepository = self::createStub(ChatUsageRepository::class);
        $chatUsageRepository->method('totalForAssociation')->willReturn($used);

        return new ChatAvailability($chatAgent, $chatUsageRepository);
    }

    private static function association(int $quota): Association
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));
        $association = Association::register('Club de voile', $slugGenerator);
        $association->changeChatTokenQuota($quota);

        return $association;
    }
}
