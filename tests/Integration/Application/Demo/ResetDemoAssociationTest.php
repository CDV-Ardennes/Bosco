<?php
declare(strict_types=1);

namespace App\Tests\Integration\Application\Demo;

use App\Application\Demo\CreateSkiClub;
use App\Application\Demo\ResetDemoAssociation;
use App\Domain\Exception\AssociationException;
use App\Domain\Model\ChatUsage;
use App\Domain\Model\Conversation;
use App\Domain\Repository\ChatUsageRepository;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Service\DocumentStorage;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(ResetDemoAssociation::class)]
#[CoversClass(CreateSkiClub::class)]
final class ResetDemoAssociationTest extends KernelTestCase
{
    private const string SLUG = 'ski-club-de-lanildut';

    private EntityManagerInterface $em;
    private Connection $connection;
    private ResetDemoAssociation $reset;
    private PhotoStorage $photoStorage;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->connection = $this->em->getConnection();
        $this->connection->beginTransaction();
        $this->reset = self::getContainer()->get(ResetDemoAssociation::class);
        $this->photoStorage = self::getContainer()->get(PhotoStorage::class);
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function testItCreatesTheDemoDataAgainAndEmptiesTheChatUsage(): void
    {
        $old = ($this->reset)(new Slug(self::SLUG), create: true);
        $oldId = (string) $old->id;
        $admin = UserFactory::createOne(['association' => $old]);
        $conversation = Conversation::start($admin);
        self::getContainer()->get(ConversationRepository::class)->save($conversation);
        self::getContainer()->get(ChatUsageRepository::class)->save(ChatUsage::record($conversation, 'model', 900_000, 100_000));
        $this->photoStorage->store($oldId.'/equipment/photo.png', 'png');
        $oldGuide = $this->usageGuidePath();
        $this->em->clear();

        $new = ($this->reset)(new Slug(self::SLUG));

        self::assertNotSame($oldId, (string) $new->id);
        self::assertSame(self::SLUG, $new->slug->value);
        self::assertSame(1, $new->chatTokenQuota);
        self::assertSame(['ski-club-de-lanildut'], $this->connection->fetchFirstColumn('SELECT slug FROM association'));
        self::assertSame(0, $this->rows('chat_usage'));
        self::assertSame(0, $this->rows('conversation'));
        self::assertSame(4, $this->rows('app_user'));
        self::assertSame(4, $this->rows('equipment'));
        self::assertSame(5, $this->rows('equipment_unit'));
        self::assertSame(2, $this->rows('defect_report'));
        self::assertSame(2, $this->rows('notification'));
        self::assertSame(1, $this->rows('maintenance'));
        self::assertSame(['ski-lanildut@example.com'], $this->connection->fetchFirstColumn("SELECT email FROM app_user WHERE role = 'ROLE_ASSOCIATION_ADMIN'"));
        self::assertFalse($this->photoExists($oldId.'/equipment/photo.png'));
        self::assertFalse($this->guideExists($oldGuide));
        self::assertStringStartsWith($new->id.'/', $this->usageGuidePath());
        self::assertTrue($this->guideExists($this->usageGuidePath()));
    }

    public function testItLeavesTheRowsAndThePhotosOfAnotherAssociationUntouched(): void
    {
        ($this->reset)(new Slug(self::SLUG), create: true);
        $other = AssociationFactory::createOne(['name' => 'Club de voile']);
        UserFactory::createOne(['association' => $other]);
        $this->photoStorage->store($other->id.'/equipment/photo.png', 'png');
        $this->em->clear();

        ($this->reset)(new Slug(self::SLUG));

        self::assertSame(['club-de-voile', 'ski-club-de-lanildut'], $this->connection->fetchFirstColumn('SELECT slug FROM association ORDER BY slug'));
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM app_user WHERE association_id = ?', [(string) $other->id]));
        self::assertTrue($this->photoExists($other->id.'/equipment/photo.png'));
    }

    public function testAnUnknownSlugFailsAndChangesNothing(): void
    {
        AssociationFactory::createOne(['name' => 'Club de voile']);

        try {
            ($this->reset)(new Slug(self::SLUG));
            self::fail('The reset of an unknown slug must fail.');
        } catch (AssociationException) {
        }

        self::assertSame(['club-de-voile'], $this->connection->fetchFirstColumn('SELECT slug FROM association'));
    }

    public function testASlugThatTheDemoDoesNotGetFailsAndChangesNothing(): void
    {
        AssociationFactory::createOne(['name' => 'Club de voile']);

        try {
            ($this->reset)(new Slug('club-de-voile'));
            self::fail('The reset must refuse a slug that is not the slug of the demo.');
        } catch (\UnexpectedValueException) {
        }

        self::assertSame(['club-de-voile'], $this->connection->fetchFirstColumn('SELECT slug FROM association'));
    }

    private function photoExists(string $path): bool
    {
        try {
            $this->photoStorage->read($path);

            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    private function usageGuidePath(): string
    {
        $path = $this->connection->fetchOne('SELECT usage_guide_path FROM equipment WHERE usage_guide_path IS NOT NULL');
        \assert(\is_string($path));

        return $path;
    }

    private function guideExists(string $path): bool
    {
        try {
            self::getContainer()->get(DocumentStorage::class)->read($path);

            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    private function rows(string $table): int
    {
        $count = $this->connection->fetchOne(\sprintf('SELECT COUNT(*) FROM %s', $table));
        \assert(\is_int($count));

        return $count;
    }
}
