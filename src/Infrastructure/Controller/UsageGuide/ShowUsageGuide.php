<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\UsageGuide;

use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Service\DocumentStorage;
use App\Infrastructure\Validator\UsageGuide;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Serves the usage guide of an equipment to anyone, like the public page of the equipment (ADR 0029, ADR 0037).
 */
#[Route(
    '/{slug}/fiche/{id}/notice.pdf',
    name: 'usage_guide_show',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET'],
)]
final readonly class ShowUsageGuide
{
    public function __construct(private DocumentStorage $documentStorage)
    {
    }

    public function __invoke(Association $association, Equipment $equipment): Response
    {
        if (null === $equipment->usageGuidePath) {
            throw new NotFoundHttpException(\sprintf('The equipment "%s" has no usage guide.', $equipment->id));
        }

        try {
            $stream = $this->documentStorage->read($equipment->usageGuidePath);
        } catch (\RuntimeException $e) {
            throw new NotFoundHttpException('The usage guide cannot be read.', $e);
        }

        // The default Cache-Control of a response, "no-cache, private": a replaced guide is not served from a cache.
        return new StreamedResponse(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, Response::HTTP_OK, [
            'Content-Type' => UsageGuide::MIME_TYPE,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
