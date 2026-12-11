<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller;

use App\Domain\Model\Association;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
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

    #[TestWith(['/'])]
    #[TestWith(['/admin'])]
    #[TestWith(['/admin/associations'])]
    #[TestWith(['/club-de-voile/tableau-de-bord'])]
    #[TestWith(['/club-de-voile/categories'])]
    public function testAnAnonymousVisitorIsRedirectedToTheLoginPage(string $path): void
    {
        $this->client->request('GET', $path);

        self::assertResponseRedirects('/login');
    }

    #[TestWith(['/club-de-voile/tableau-de-bord'])]
    #[TestWith(['/club-de-voile/categories'])]
    #[TestWith(['/club-de-voile/categories/new'])]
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
    public function testASuperAdminIsDeniedOnThePagesOfAnAssociation(string $path): void
    {
        $this->client->loginUser(UserFactory::new()->superAdmin()->create());

        $this->client->request('GET', $path);

        self::assertResponseStatusCodeSame(403);
    }

    #[TestWith(['/admin'])]
    #[TestWith(['/admin/associations'])]
    public function testAMemberIsDeniedOnThePlatformPages(string $path): void
    {
        $this->client->loginUser(UserFactory::new()->associationAdmin()->create(['association' => $this->association]));

        $this->client->request('GET', $path);

        self::assertResponseStatusCodeSame(403);
    }
}
