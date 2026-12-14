<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Mercure;

use App\Domain\Model\Association;
use App\Domain\Model\Inventory;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\InventoryRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The cookie that authorizes the browser on the hub, and the single connection of a page (ADR 0022).
 */
final class SubscriberCookieTest extends WebTestCase
{
    private const string COOKIE = '__Secure-mercure_access_token';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        // Another association: its topics are never granted.
        AssociationFactory::createOne(['name' => 'Ski club']);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testAMemberMaySubscribeToTheSessionsOfTheirAssociationOnly(): void
    {
        $member = UserFactory::createOne(['association' => $this->association]);
        $this->client->loginUser($member);

        $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        $cookie = $this->cookie();
        self::assertTrue($cookie->isHttpOnly());
        self::assertTrue($cookie->isSecure());
        self::assertSame(Cookie::SAMESITE_STRICT, $cookie->getSameSite());
        self::assertSame('/.well-known/mercure', $cookie->getPath());
        $claims = self::claims($cookie);
        self::assertSame(self::env('MERCURE_ISSUER'), $claims['iss']);
        self::assertSame(self::env('MERCURE_PUBLIC_URL'), $claims['aud']);
        self::assertSame([[
            'type' => 'https://mercure.rocks/authorization-detail',
            'actions' => ['subscribe'],
            'topics' => [
                ['match' => $this->topic('inventories')],
                ['match' => $this->topic('users/'.$member->id.'/chat')],
                ['match' => $this->topic('inventories').'/:id', 'match_type' => 'urlpattern'],
            ],
        ]], $claims['authorization_details']);
    }

    public function testAnAdminMaySubscribeToTheNotificationsToo(): void
    {
        $admin = UserFactory::new()->associationAdmin()->create(['association' => $this->association]);
        $this->client->loginUser($admin);

        $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertSame([[
            'type' => 'https://mercure.rocks/authorization-detail',
            'actions' => ['subscribe'],
            'topics' => [
                ['match' => $this->topic('inventories')],
                ['match' => $this->topic('users/'.$admin->id.'/chat')],
                ['match' => $this->topic('notifications')],
                ['match' => $this->topic('inventories').'/:id', 'match_type' => 'urlpattern'],
            ],
        ]], self::claims($this->cookie())['authorization_details']);
    }

    public function testAPageOpensOneConnectionToTheTopicsItDeclares(): void
    {
        $this->client->loginUser(UserFactory::new()->associationAdmin()->create(['association' => $this->association]));

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        $controllers = $crawler->filter('[data-controller~="mercure"]');
        self::assertCount(1, $controllers);
        self::assertSame(
            self::env('MERCURE_PUBLIC_URL').'?match='.rawurlencode($this->topic('inventories')).'&match='.rawurlencode($this->topic('notifications')),
            $controllers->attr('data-mercure-url-value'),
        );
    }

    public function testTheSessionPageSubscribesToItsSession(): void
    {
        $user = UserFactory::createOne(['association' => $this->association]);
        $category = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]);
        $equipment = EquipmentFactory::createOne(['category' => $category, 'unitLabels' => ['M1']]);
        $inventory = Inventory::start($equipment, $user);
        self::getContainer()->get(InventoryRepository::class)->save($inventory);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/club-de-voile/materiel/'.$equipment->id.'/inventaires/'.$inventory->id);

        self::assertSame(
            self::env('MERCURE_PUBLIC_URL').'?match='.rawurlencode($this->topic('inventories').'/'.$inventory->id),
            $crawler->filter('[data-controller~="mercure"]')->attr('data-mercure-url-value'),
        );
        self::assertSelectorExists('main #live-inventory[data-live-region] #drafts-title, main #live-inventory[data-live-region] #sheets-title');
    }

    public function testAPageWithoutTopicOpensNoConnectionButSetsTheCookie(): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));

        $this->client->request('GET', '/club-de-voile/materiel');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-controller~="mercure"]');
        $this->cookie();
    }

    public function testASuperAdminGetsNoCookie(): void
    {
        $this->client->loginUser(UserFactory::new()->superAdmin()->create());

        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertNull($this->client->getResponse()->headers->getCookies()[0] ?? null);
        self::assertSelectorNotExists('[data-controller~="mercure"]');
    }

    public function testTheLogoutClearsTheCookie(): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));
        $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        $this->client->submitForm('Se déconnecter');

        $cookie = $this->cookie();
        self::assertTrue($cookie->isCleared());
        self::assertSame('/.well-known/mercure', $cookie->getPath());
    }

    public function testThePagesNeverContainTheKey(): void
    {
        $key = self::env('MERCURE_JWT_SECRET');
        $this->client->loginUser(UserFactory::new()->associationAdmin()->create(['association' => $this->association]));

        foreach (['/club-de-voile/tableau-de-bord', '/club-de-voile/notifications', '/club-de-voile/materiel'] as $url) {
            $this->client->request('GET', $url);
            $response = $this->client->getResponse();

            self::assertStringNotContainsString($key, (string) $response->getContent());
            self::assertStringNotContainsString($key, (string) $response->headers);
        }
    }

    private function cookie(): Cookie
    {
        foreach ($this->client->getResponse()->headers->getCookies() as $cookie) {
            if (self::COOKIE === $cookie->getName()) {
                return $cookie;
            }
        }

        self::fail('The response sets no Mercure cookie.');
    }

    /**
     * @return array<string, mixed>
     */
    private static function claims(Cookie $cookie): array
    {
        [, $payload] = explode('.', (string) $cookie->getValue());

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode(base64_decode(strtr($payload, '-_', '+/')), true, flags: \JSON_THROW_ON_ERROR);

        return $decoded;
    }

    private static function env(string $name): string
    {
        $value = $_SERVER[$name] ?? null;
        self::assertIsString($value);

        return $value;
    }

    private function topic(string $name): string
    {
        return 'http://localhost/associations/'.$this->association->id.'/'.$name;
    }
}
