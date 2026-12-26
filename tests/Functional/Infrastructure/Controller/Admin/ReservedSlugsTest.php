<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Admin;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Infrastructure\Slug\ReservedSlugs;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

final class ReservedSlugsTest extends WebTestCase
{
    public function testEveryFirstPartOfAPlatformUrlIsReserved(): void
    {
        self::createClient();
        $missing = [];
        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $route) {
            $segment = explode('/', $route->getPath())[1];
            try {
                $slug = new Slug($segment);
            } catch (ValueObjectException) {
                // "/", "/{slug}/...", "/sw.js", "/E/{code}": no slug looks like this.
                continue;
            }
            if (!ReservedSlugs::contains($slug)) {
                $missing[] = $segment;
            }
        }

        self::assertSame([], array_values(array_unique($missing)), 'Add these slugs to ReservedSlugs.');
    }

    public function testASlugThatStartsWithMcpUsesTheMainFirewall(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $connection->beginTransaction();
        try {
            $client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne(['name' => 'MCP Sedan'])]));

            $client->request('GET', '/mcp-sedan/tableau-de-bord');

            self::assertResponseIsSuccessful();
        } finally {
            $connection->rollBack();
        }
    }
}
