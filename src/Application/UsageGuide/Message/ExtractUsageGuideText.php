<?php
declare(strict_types=1);

namespace App\Application\UsageGuide\Message;

/**
 * Extracts the text of a usage guide in the worker, after its upload (ADR 0037).
 */
final readonly class ExtractUsageGuideText
{
    public function __construct(
        public string $associationId,
        public string $equipmentId,
        public string $guidePath,
    ) {
    }
}
