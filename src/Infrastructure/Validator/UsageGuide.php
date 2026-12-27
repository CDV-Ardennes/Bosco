<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * The usage guide of an equipment: a PDF, up to 20 MB (ADR 0037).
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class UsageGuide extends Compound
{
    public const string MIME_TYPE = 'application/pdf';

    protected function getConstraints(array $options): array
    {
        return [new Assert\File(maxSize: '20M', mimeTypes: [self::MIME_TYPE], mimeTypesMessage: 'Send a PDF file.')];
    }
}
