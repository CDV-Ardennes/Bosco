<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Doctrine;

use App\Domain\Model\Association;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\Service\TransactionRunner;
use App\Infrastructure\Doctrine\DoctrineTransactionRunner;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(DoctrineTransactionRunner::class)]
final class DoctrineTransactionRunnerTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheSavesOfAFailedOperationAreRolledBack(): void
    {
        $repository = self::getContainer()->get(AssociationRepository::class);
        $association = Association::register('Club de voile', self::getContainer()->get(SlugGenerator::class));

        try {
            self::getContainer()->get(TransactionRunner::class)->run(static function () use ($repository, $association): void {
                $repository->save($association);

                throw new \RuntimeException('The second save fails.');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame(0, $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM association WHERE id = ?', [(string) $association->id]));
    }

    public function testItReturnsTheResultOfTheOperation(): void
    {
        $result = random_int(1, 100);

        self::assertSame($result, self::getContainer()->get(TransactionRunner::class)->run(static fn (): int => $result));
    }
}
