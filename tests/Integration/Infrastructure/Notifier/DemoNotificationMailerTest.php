<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Notifier;

use App\Application\Notification\NewDefectReportNotification;
use App\Domain\Model\Association;
use App\Domain\Model\Notification;
use App\Domain\Service\NotificationMailer;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\DefectReportFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Infrastructure\Notifier\DemoNotificationMailer;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * DEMO_ASSOCIATION is "ski-club-de-lanildut" in the test environment (.env.test).
 */
#[CoversClass(DemoNotificationMailer::class)]
final class DemoNotificationMailerTest extends KernelTestCase
{
    private NotificationMailer $mailer;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->mailer = self::getContainer()->get(NotificationMailer::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheDemoAssociationSendsNoEmail(): void
    {
        $this->mailer->sendToAdmins($this->notification(AssociationFactory::createOne(['name' => 'Ski club de Lanildut'])));

        self::assertEmailCount(0);
    }

    public function testAnotherAssociationSendsTheEmail(): void
    {
        $this->mailer->sendToAdmins($this->notification(AssociationFactory::createOne(['name' => 'Club de voile'])));

        self::assertEmailCount(1);
    }

    private function notification(Association $association): Notification
    {
        UserFactory::new()->associationAdmin()->create(['association' => $association]);
        $equipment = EquipmentFactory::new()->individual()->create(['category' => CategoryFactory::new(['association' => $association])]);

        return Notification::notify(NewDefectReportNotification::fromDefectReport(DefectReportFactory::createOne(['equipment' => $equipment])));
    }
}
