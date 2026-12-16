<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Application\Photo\PhotoUpload;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Turns the photo of a form, checked by the Photo constraint, into the PhotoUpload of the use cases.
 */
final class UploadedPhoto
{
    public static function from(?UploadedFile $file): ?PhotoUpload
    {
        return null === $file ? null : new PhotoUpload($file->getContent(), $file->guessExtension() ?? $file->getClientOriginalExtension());
    }
}
