<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Health;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CheckHealthTest extends WebTestCase
{
    public function testItAnswers200WhenTheDatabaseAnswers(): void
    {
        $client = self::createClient();

        $client->request('GET', '/healthz');

        self::assertResponseStatusCodeSame(200);
        self::assertResponseNotHasHeader('Set-Cookie');
    }

    public function testItAnswers503WhenTheDatabaseDoesNotAnswer(): void
    {
        $client = self::createClient();
        // Nothing listens on port 1 of the host: the connection fails at once.
        $params = new DsnParser(['postgresql' => 'pdo_pgsql'])->parse('postgresql://app:app@127.0.0.1:1/app?serverVersion=18');
        self::getContainer()->set(Connection::class, DriverManager::getConnection($params));

        $client->request('GET', '/healthz');

        self::assertResponseStatusCodeSame(503);
        self::assertResponseNotHasHeader('Set-Cookie');
    }
}
