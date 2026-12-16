<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * A photo of an inventory sheet, of a defect report or of a chatbot message: JPEG, PNG, WebP or HEIC, up to 10 MB
 * (ADR 0014, ADR 0017).
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class Photo extends Compound
{
    public const array MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/heic'];

    protected function getConstraints(array $options): array
    {
        return [new Assert\Image(maxSize: '10M', mimeTypes: self::MIME_TYPES, mimeTypesMessage: 'Send a JPEG, PNG, WebP or HEIC photo.')];
    }
}
