<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Mcp;

use App\Application\AccessToken\IssuedPersonalAccessToken;
use App\Application\AccessToken\IssuePersonalAccessToken;
use App\Application\AccessToken\RevokePersonalAccessToken;
use App\Domain\Model\User;
use App\Domain\Repository\PersonalAccessTokenRepository;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Infrastructure\Security\ChatToken;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The MCP firewall authenticates the requests with a personal access token (ADR 0021), or with the internal token of
 * the chatbot (ADR 0024).
 */
final class McpAuthenticationTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use McpClientTrait;

    private EntityManagerInterface $em;
    private User $member;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->member = UserFactory::createOne();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testAValidTokenOpensASessionAndIsMarkedUsed(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $issued = $this->issue(null);

        $result = $this->mcp($issued->secret, 'ping');

        self::assertSame([], self::at($result, 'result'));
        $this->em->clear();
        \assert(null !== $this->member->association);
        $token = self::getContainer()->get(PersonalAccessTokenRepository::class)->get($this->member->association->id, $issued->token->id);
        self::assertEquals(new \DateTimeImmutable('2026-12-14 10:00:00'), $token->lastUsedAt);
    }

    public function testARequestWithoutTokenIsUnauthorized(): void
    {
        $response = $this->post(null, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']);

        self::assertSame(401, $response->getStatusCode());
        self::assertStringStartsWith('Bearer', (string) $response->headers->get('WWW-Authenticate'));
    }

    public function testAnUnknownTokenIsUnauthorized(): void
    {
        $this->issue(null);

        self::assertSame(401, $this->post('bosco_pat_unknown', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->getStatusCode());
    }

    public function testARevokedTokenIsUnauthorized(): void
    {
        $issued = $this->issue(null);
        \assert(null !== $this->member->association);
        self::getContainer()->get(RevokePersonalAccessToken::class)($this->member->association->id, $issued->token->id);

        self::assertSame(401, $this->post($issued->secret, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->getStatusCode());
    }

    public function testAnExpiredTokenIsUnauthorized(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $issued = $this->issue(new \DateTimeImmutable('2026-12-15 10:00:00'));
        self::mockTime('2026-12-15 10:00:00');

        self::assertSame(401, $this->post($issued->secret, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->getStatusCode());
    }

    public function testTheInternalTokenOfTheChatbotAuthenticatesItsUser(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $token = self::getContainer()->get(ChatToken::class)->issue($this->member);

        self::assertSame([], self::at($this->mcp($token, 'ping'), 'result'));
    }

    public function testTheInternalTokenOfTheChatbotExpiresAfterAFewMinutes(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $token = self::getContainer()->get(ChatToken::class)->issue($this->member);
        self::mockTime('2026-12-14 10:05:00');

        self::assertSame(401, $this->post($token, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->getStatusCode());
    }

    public function testTheInternalTokenOfAUserWhoLeftTheAssociationIsUnauthorized(): void
    {
        $token = self::getContainer()->get(ChatToken::class)->issue($this->member);
        $this->em->remove($this->member);
        $this->em->flush();

        self::assertSame(401, $this->post($token, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->getStatusCode());
        self::assertSame(401, $this->post('bosco_chat_forged.signature', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->getStatusCode());
    }

    private function issue(?\DateTimeImmutable $expiresAt): IssuedPersonalAccessToken
    {
        return self::getContainer()->get(IssuePersonalAccessToken::class)($this->member, 'Chatbot', $expiresAt);
    }
}
