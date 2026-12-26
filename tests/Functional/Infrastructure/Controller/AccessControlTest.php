<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller;

use App\Domain\Model\Association;
use App\Domain\Model\ProcessingMode;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AccessControlTest extends WebTestCase
{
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
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    #[TestWith(['/tableau-de-bord'])]
    #[TestWith(['/admin'])]
    #[TestWith(['/admin/associations'])]
    #[TestWith(['/admin/utilisateurs'])]
    #[TestWith(['/club-de-voile/tableau-de-bord'])]
    #[TestWith(['/club-de-voile/categories'])]
    #[TestWith(['/club-de-voile/materiel'])]
    #[TestWith(['/club-de-voile/signalements'])]
    #[TestWith(['/club-de-voile/notifications'])]
    public function testAnAnonymousVisitorIsRedirectedToTheLoginPage(string $path): void
    {
        $this->client->request('GET', $path);

        self::assertResponseRedirects('/login');
    }

    #[TestWith(['/club-de-voile/tableau-de-bord'])]
    #[TestWith(['/club-de-voile/categories'])]
    #[TestWith(['/club-de-voile/categories/new'])]
    #[TestWith(['/club-de-voile/materiel'])]
    #[TestWith(['/club-de-voile/materiel/new'])]
    #[TestWith(['/club-de-voile/signalements'])]
    #[TestWith(['/club-de-voile/notifications'])]
    public function testAMemberOfAnotherAssociationIsDenied(string $path): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne()]));

        $this->client->request('GET', $path);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAMemberOfAnotherAssociationCannotOpenACategory(): void
    {
        $category = CategoryFactory::createOne(['association' => $this->association]);
        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne()]));

        $this->client->request('GET', '/club-de-voile/categories/'.$category->id);

        self::assertResponseStatusCodeSame(403);
    }

    #[TestWith(['/club-de-voile/tableau-de-bord'])]
    #[TestWith(['/club-de-voile/categories'])]
    #[TestWith(['/club-de-voile/materiel'])]
    #[TestWith(['/club-de-voile/signalements'])]
    #[TestWith(['/club-de-voile/notifications'])]
    public function testASuperAdminIsDeniedOnThePagesOfAnAssociation(string $path): void
    {
        $this->client->loginUser(UserFactory::new()->superAdmin()->create());

        $this->client->request('GET', $path);

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * Each action on an equipment of the association, with its method.
     */
    #[TestWith(['GET', ''])]
    #[TestWith(['GET', '/edit'])]
    #[TestWith(['POST', '/edit'])]
    #[TestWith(['POST', '/delete'])]
    #[TestWith(['POST', '/transitions/decommission'])]
    #[TestWith(['POST', '/units'])]
    public function testAMemberOfAnotherAssociationCannotTouchAnEquipment(string $method, string $action): void
    {
        $equipment = EquipmentFactory::createOne([
            'category' => CategoryFactory::new(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]),
        ]);
        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne()]));

        $this->client->request($method, '/club-de-voile/materiel/'.$equipment->id.$action);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAMemberOfAnotherAssociationCannotCreateEquipmentInACategory(): void
    {
        $category = CategoryFactory::createOne(['association' => $this->association]);
        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne()]));

        $this->client->request('GET', '/club-de-voile/materiel/new/'.$category->id);

        self::assertResponseStatusCodeSame(403);
    }

    #[TestWith(['GET', '/admin'])]
    #[TestWith(['GET', '/admin/associations'])]
    #[TestWith(['GET', '/admin/associations/new'])]
    #[TestWith(['GET', '/admin/associations/{association}'])]
    #[TestWith(['GET', '/admin/associations/{association}/edit'])]
    #[TestWith(['GET', '/admin/associations/{association}/quota'])]
    #[TestWith(['GET', '/admin/associations/{association}/membres/new'])]
    #[TestWith(['POST', '/admin/associations/{association}/deactivate'])]
    #[TestWith(['POST', '/admin/associations/{association}/reactivate'])]
    #[TestWith(['GET', '/admin/utilisateurs'])]
    #[TestWith(['GET', '/admin/utilisateurs/new'])]
    #[TestWith(['GET', '/admin/utilisateurs/{user}'])]
    #[TestWith(['POST', '/admin/utilisateurs/{user}'])]
    #[TestWith(['POST', '/admin/utilisateurs/{user}/delete'])]
    public function testAMemberAndAnAssociationAdminAreDeniedOnThePlatformPages(string $method, string $path): void
    {
        $admin = UserFactory::new()->associationAdmin()->create(['association' => $this->association]);
        $member = UserFactory::createOne(['association' => $this->association]);

        foreach ([$admin, $member] as $user) {
            $this->client->loginUser($user);
            $this->client->request($method, strtr($path, ['{association}' => (string) $this->association->id, '{user}' => (string) $member->id]));

            self::assertResponseStatusCodeSame(403);
        }
    }
}
