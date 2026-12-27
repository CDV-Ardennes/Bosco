<?php
declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Domain\Service\PdfTextExtractor;
use Psr\Log\LoggerInterface;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(PdfTextExtractor::class)]
final readonly class SmalotPdfTextExtractor implements PdfTextExtractor
{
    /** The size of one decoded stream, in bytes. ADR 0037 has the measures. */
    private const int DECODE_LIMIT = 16_000_000;

    public function __construct(private LoggerInterface $logger)
    {
    }

    public function extract(string $pdf): string
    {
        $config = new Config();
        $config->setRetainImageContent(false);
        $config->setDecodeMemoryLimit(self::DECODE_LIMIT);

        try {
            $text = new Parser([], $config)->parseContent($pdf)->getText();
        } catch (\Throwable $e) {
            // The library throws \Exception, and \Error on some broken files.
            $this->logger->notice('The text of a PDF cannot be extracted: {message}', ['message' => $e->getMessage()]);

            return '';
        }

        // PostgreSQL refuses a NUL character and invalid UTF-8.
        return trim(str_replace("\0", '', mb_scrub($text, 'UTF-8')));
    }
}
