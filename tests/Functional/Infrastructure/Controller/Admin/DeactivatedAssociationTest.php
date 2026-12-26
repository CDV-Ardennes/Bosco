<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Admin;

use App\Application\AccessToken\IssuePersonalAccessToken;
use App\Domain\Model\Association;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\AssociationRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Infrastructure\Security\ChatToken;
use App\Tests\Functional\Infrastructure\Mcp\McpClientTrait;
use App\Tests\Support\FakeOidcProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * What the deactivation of an association closes, and the reactivation opens again (ADR 0035).
 */
final class DeactivatedAssociationTest extends WebTestCase
{
    use McpClientTrait;

    private EntityManagerInterface $em;
    private Association $association;
    private User $member;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $this->member = UserFactory::createOne(['association' => $this->association]);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testAMemberCannotLogInUntilTheReactivation(): void
    {
        $coupee = FakeOidcProvider::replace(self::getContainer());
        $this->setActive(false);

        $coupee->logIn($this->client, $this->member->email->value);

        self::assertResponseRedirects('/connexion/echec');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextSame('[role="alert"]', 'Votre association est désactivée.');
        self::assertSelectorExists('form[action="/connexion/autre-compte"] button:contains("Se connecter avec un autre compte")');
        self::assertSame('/contact?sujet=question', $crawler->filter('main')->selectLink('Contactez l’équipe de Bosco.')->attr('href'));

        $this->setActive(true);
        $coupee->logIn($this->client, $this->member->email->value);
        self::assertResponseRedirects('/tableau-de-bord');
    }

    public function testAnOpenSessionEndsAtTheNextRequest(): void
    {
        $this->client->loginUser($this->member);
        $this->client->request('GET', '/club-de-voile/tableau-de-bord');
        self::assertResponseIsSuccessful();

        $this->setActive(false);

        $this->client->request('GET', '/club-de-voile/tableau-de-bord');
        self::assertResponseRedirects('/login');
        self::assertNull(self::getContainer()->get('security.token_storage')->getToken());

        // The session doesn't come back with the association.
        $this->setActive(true);
        $this->client->request('GET', '/club-de-voile/tableau-de-bord');
        self::assertResponseRedirects('/login');
    }

    public function testTheAccessTokensAndTheChatbotStopThenWorkAgain(): void
    {
        $secrets = [
            self::getContainer()->get(IssuePersonalAccessToken::class)($this->member, 'Chatbot', null)->secret,
            self::getContainer()->get(ChatToken::class)->issue($this->member),
        ];
        $ping = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'];

        $this->setActive(false);
        foreach ($secrets as $secret) {
            self::assertSame(401, $this->post($secret, $ping)->getStatusCode());
        }

        $this->setActive(true);
        foreach ($secrets as $secret) {
            self::assertSame([], self::at($this->mcp($secret, 'ping'), 'result'));
        }
    }

    public function testThePublicPagesAndTheShortUrlsAnswer404ThenWorkAgain(): void
    {
        $equipment = EquipmentFactory::createOne([
            'category' => CategoryFactory::new(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]),
            'unitLabels' => ['M1'],
        ]);
        $unit = $equipment->units()[0];
        $pages = [
            '/club-de-voile/fiche/'.$equipment->id => 200,
            '/club-de-voile/fiche/'.$equipment->id.'/'.$unit->id => 200,
            '/club-de-voile/signaler/'.$equipment->id => 200,
            '/E/'.$equipment->shortCode->value => 302,
            '/U/'.$unit->shortCode->value => 302,
        ];

        foreach ([true, false, true] as $active) {
            $this->setActive($active);
            foreach ($pages as $page => $status) {
                $this->client->request('GET', $page);
                self::assertSame($active ? $status : 404, $this->client->getResponse()->getStatusCode(), $page);
            }
        }
    }

    private function setActive(bool $active): void
    {
        $this->em->clear();
        $association = self::getContainer()->get(AssociationRepository::class)->get($this->association->id);
        $active ? $association->reactivate() : $association->deactivate();
        $this->em->flush();
        $this->em->clear();
    }
}
