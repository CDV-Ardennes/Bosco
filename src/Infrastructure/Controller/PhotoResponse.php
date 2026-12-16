<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Domain\Service\PhotoStorage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Streams a photo of the PhotoStorage, which is never public, to a member of the association (ADR 0014, ADR 0017).
 */
final readonly class PhotoResponse
{
    public function __construct(private PhotoStorage $photoStorage)
    {
    }

    /**
     * @throws NotFoundHttpException when there is no photo, or when it cannot be read
     */
    public function of(?string $path): Response
    {
        if (null === $path) {
            throw new NotFoundHttpException('There is no photo.');
        }

        try {
            $stream = $this->photoStorage->read($path);
            $mimeType = $this->photoStorage->mimeType($path);
        } catch (\RuntimeException $e) {
            throw new NotFoundHttpException('The photo cannot be read.', $e);
        }

        // The default Cache-Control of a response, "no-cache, private", keeps the photo out of shared caches.
        return new StreamedResponse(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, Response::HTTP_OK, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
