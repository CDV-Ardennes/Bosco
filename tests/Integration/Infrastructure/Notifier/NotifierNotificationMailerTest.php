<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Notifier;

use App\Application\Notification\NewDefectReportNotification;
use App\Domain\Model\Notification;
use App\Domain\Service\NotificationMailer;
use App\Domain\ValueObject\Email;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\DefectReportFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Infrastructure\Notifier\AssociationEmailNotification;
use App\Infrastructure\Notifier\NotifierNotificationMailer;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email as MimeEmail;

#[CoversClass(NotifierNotificationMailer::class)]
#[CoversClass(AssociationEmailNotification::class)]
final class NotifierNotificationMailerTest extends KernelTestCase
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

    public function testItSendsOneEmailToEachAdminOfTheAssociation(): void
    {
        $association = AssociationFactory::createOne(['name' => 'Club de voile']);
        UserFactory::new()->associationAdmin()->create(['association' => $association, 'email' => new Email('jeanne@example.com')]);
        UserFactory::new()->associationAdmin()->create(['association' => $association, 'email' => new Email('paul@example.com')]);
        UserFactory::createOne(['association' => $association, 'email' => new Email('member@example.com')]);
        UserFactory::new()->associationAdmin()->create(['email' => new Email('other-admin@example.com')]);
        $equipment = EquipmentFactory::new()->individual()->create(['category' => CategoryFactory::new(['association' => $association]), 'name' => 'Minibus']);
        $report = DefectReportFactory::createOne(['equipment' => $equipment, 'title' => 'Voyant moteur allumé']);

        $this->mailer->sendToAdmins(Notification::notify(NewDefectReportNotification::fromDefectReport($report)));

        self::assertEmailCount(2);
        $recipients = [];
        foreach (self::getMailerMessages() as $email) {
            self::assertEmailHeaderSame($email, 'Subject', 'Club de voile : Nouveau signalement');
            self::assertEmailAddressContains($email, 'From', 'notifications@bosco.localhost');
            self::assertEmailHtmlBodyContains($email, '« Voyant moteur allumé » sur Minibus.');
            self::assertEmailTextBodyContains($email, '/club-de-voile/signalements/'.$report->id);
            \assert($email instanceof MimeEmail);
            $recipients[] = implode(',', array_map(static fn (Address $address): string => $address->getAddress(), $email->getTo()));
        }
        sort($recipients);
        self::assertSame(['jeanne@example.com', 'paul@example.com'], $recipients);
    }

    public function testItSendsNothingWithoutAnAdmin(): void
    {
        $report = DefectReportFactory::createOne();

        $this->mailer->sendToAdmins(Notification::notify(NewDefectReportNotification::fromDefectReport($report)));

        self::assertEmailCount(0);
    }
}
