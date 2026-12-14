<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Exception\PersonalAccessTokenException;
use App\Domain\Model\PersonalAccessToken;
use App\Domain\Model\User;
use App\Domain\Repository\PersonalAccessTokenRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Infrastructure\Repository\DoctrinePersonalAccessTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(DoctrinePersonalAccessTokenRepository::class)]
final class DoctrinePersonalAccessTokenRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private PersonalAccessTokenRepository $repository;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->repository = self::getContainer()->get(PersonalAccessTokenRepository::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItRoundTripsAToken(): void
    {
        // The columns store whole seconds.
        self::mockTime('2026-12-14 10:00:00');
        $user = UserFactory::createOne();
        $token = $this->issue($user, 'Chatbot', 'secret', new \DateTimeImmutable('2027-03-14 10:00:00'));
        $this->em->clear();

        \assert(null !== $user->association);
        $loaded = $this->repository->get($user->association->id, $token->id);

        self::assertNotSame($token, $loaded);
        self::assertSame((string) $user->id, (string) $loaded->user->id);
        self::assertSame((string) $user->association->id, (string) $loaded->association->id);
        self::assertSame('Chatbot', $loaded->label);
        self::assertSame(PersonalAccessToken::hash('secret'), $loaded->tokenHash);
        self::assertEquals(new \DateTimeImmutable('2027-03-14 10:00:00'), $loaded->expiresAt);
        self::assertNull($loaded->lastUsedAt);
        self::assertNull($loaded->revokedAt);
    }

    public function testATokenOfAnotherAssociationIsNotFound(): void
    {
        $token = $this->issue(UserFactory::createOne(), 'Chatbot', 'secret');

        $this->expectException(PersonalAccessTokenException::class);

        $this->repository->get(AssociationFactory::createOne()->id, $token->id);
    }

    public function testItFindsATokenByTheHashOfItsSecretInEveryAssociation(): void
    {
        $token = $this->issue(UserFactory::createOne(), 'Chatbot', 'secret');
        $this->issue(UserFactory::createOne(), 'Other', 'other-secret');
        $this->em->clear();

        self::assertSame((string) $token->id, (string) $this->repository->findByHash(PersonalAccessToken::hash('secret'))?->id);
        self::assertNull($this->repository->findByHash(PersonalAccessToken::hash('unknown')));
    }

    public function testItListsTheTokensOfAUserAndOfAnAssociationTheMostRecentFirst(): void
    {
        $association = AssociationFactory::createOne();
        $jane = UserFactory::createOne(['association' => $association]);
        $john = UserFactory::createOne(['association' => $association]);
        self::mockTime('2026-12-14 09:00:00');
        $first = $this->issue($jane, 'First', 'a');
        self::mockTime('2026-12-14 10:00:00');
        $second = $this->issue($jane, 'Second', 'b');
        $johns = $this->issue($john, 'John', 'c');
        $this->issue(UserFactory::createOne(), 'Elsewhere', 'd');

        self::assertSame(
            [(string) $second->id, (string) $first->id],
            array_map(static fn (PersonalAccessToken $token): string => (string) $token->id, $this->repository->listByUser($association->id, $jane->id)),
        );
        self::assertEqualsCanonicalizing(
            [(string) $first->id, (string) $second->id, (string) $johns->id],
            array_map(static fn (PersonalAccessToken $token): string => (string) $token->id, $this->repository->listByAssociation($association->id)),
        );
        self::assertSame([], $this->repository->listByUser(AssociationFactory::createOne()->id, $jane->id));
    }

    public function testItMarksATokenUsed(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $user = UserFactory::createOne();
        $token = $this->issue($user, 'Chatbot', 'secret');

        $this->repository->markUsed($token->id, new \DateTimeImmutable('2026-12-14 11:30:00'));
        $this->em->clear();

        \assert(null !== $user->association);
        self::assertEquals(new \DateTimeImmutable('2026-12-14 11:30:00'), $this->repository->get($user->association->id, $token->id)->lastUsedAt);
    }

    public function testDeletingTheUserDeletesTheirTokens(): void
    {
        $user = UserFactory::createOne();
        $token = $this->issue($user, 'Chatbot', 'secret');

        $this->em->getConnection()->executeStatement('DELETE FROM app_user WHERE id = ?', [(string) $user->id]);
        $this->em->clear();

        self::assertNull($this->repository->findByHash($token->tokenHash));
    }

    private function issue(User $user, string $label, string $secret, ?\DateTimeImmutable $expiresAt = null): PersonalAccessToken
    {
        $token = PersonalAccessToken::issue($user, $label, PersonalAccessToken::hash($secret), $expiresAt);
        $this->repository->save($token);

        return $token;
    }
}
