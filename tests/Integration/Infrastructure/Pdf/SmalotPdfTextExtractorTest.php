<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Pdf;

use App\Domain\Service\PdfTextExtractor;
use App\Infrastructure\Pdf\SmalotPdfTextExtractor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(SmalotPdfTextExtractor::class)]
final class SmalotPdfTextExtractorTest extends KernelTestCase
{
    public function testItExtractsTheTextOfEveryPage(): void
    {
        $text = self::extract((string) file_get_contents(__DIR__.'/../../../../src/Application/Demo/notice-minibus.pdf'));

        self::assertStringStartsWith('Minibus 9 places', $text);
        self::assertStringContainsString('3,2 bars à l’avant', $text);
        self::assertStringContainsString('Videz les poubelles', $text);
        self::assertStringNotContainsString("\0", $text);
    }

    #[TestWith(['scanned.pdf'], 'a scanned page is an image')]
    #[TestWith(['encrypted.pdf'], 'an encrypted file cannot be read')]
    public function testAPdfWithoutReadableTextGivesAnEmptyText(string $file): void
    {
        self::assertSame('', self::extract((string) file_get_contents(__DIR__.'/../../../Fixtures/pdf/'.$file)));
    }

    public function testABrokenFileGivesAnEmptyText(): void
    {
        self::assertSame('', self::extract("%PDF-1.7\nnot a PDF"));
    }

    public function testAnImageOverTheDecodeLimitLeavesTheTextReadable(): void
    {
        $image = (string) gzcompress(str_repeat("\0", 30_000_000));
        $content = 'BT /F 20 Tf 40 700 Td (Texte de la notice) Tj ET';
        $objects = [
            '<</Type/Catalog/Pages 2 0 R>>',
            '<</Type/Pages/Count 1/Kids[3 0 R]>>',
            '<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Contents 4 0 R/Resources<</Font<</F 5 0 R>>/XObject<</I 6 0 R>>>>>>',
            \sprintf("<</Length %d>>\nstream\n%s\nendstream", \strlen($content), $content),
            '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>',
            \sprintf("<</Type/XObject/Subtype/Image/Width 5000/Height 2000/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/FlateDecode/Length %d>>\nstream\n%s\nendstream", \strlen($image), $image),
        ];
        $pdf = "%PDF-1.5\n";
        $offsets = '';
        foreach ($objects as $index => $object) {
            $offsets .= \sprintf("%010d 00000 n \n", \strlen($pdf));
            $pdf .= \sprintf("%d 0 obj\n%s\nendobj\n", $index + 1, $object);
        }
        $xref = \strlen($pdf);
        $pdf .= \sprintf("xref\n0 7\n0000000000 65535 f \n%strailer\n<</Size 7/Root 1 0 R>>\nstartxref\n%d\n%%%%EOF\n", $offsets, $xref);

        self::assertSame('Texte de la notice', self::extract($pdf));
    }

    private static function extract(string $pdf): string
    {
        return self::getContainer()->get(PdfTextExtractor::class)->extract($pdf);
    }
}
