<?php
declare(strict_types=1);

namespace App\Domain\Service;

interface PdfTextExtractor
{
    /**
     * @param string $pdf the bytes of the file
     *
     * @return string the text, empty when the PDF has no readable text: a scanned, encrypted or broken file
     */
    public function extract(string $pdf): string;
}
