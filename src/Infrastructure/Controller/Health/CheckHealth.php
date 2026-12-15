<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Health;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The readiness probe of Kubernetes (ADR 0028). It checks that the database answers, never the schema: Helm runs the
 * migrations only once the new pods are ready.
 */
#[Route('/healthz', name: 'health', methods: ['GET'])]
final readonly class CheckHealth
{
    public function __construct(private Connection $connection)
    {
    }

    public function __invoke(): Response
    {
        try {
            $this->connection->executeQuery('SELECT 1');
        } catch (Exception) {
            // The FrankenPHP worker keeps the connection between requests. Closing it makes the next probe reconnect
            // when the database is back.
            $this->connection->close();

            return new Response('Database unavailable', Response::HTTP_SERVICE_UNAVAILABLE, ['Cache-Control' => 'no-store']);
        }

        return new Response('OK', headers: ['Cache-Control' => 'no-store']);
    }
}
