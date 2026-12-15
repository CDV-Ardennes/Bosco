<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Chat;

use App\Application\Chat\CsvFile;
use App\Domain\Exception\ChatException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CsvFile::class)]
final class CsvFileTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../Fixtures/csv/';

    public function testTheGeneralInventoryKeepsTheRowsThatCount(): void
    {
        $file = CsvFile::read((string) file_get_contents(self::FIXTURES.'inventaire-general-cvvfcm.csv'), 'Inventaire Général CVVFCM - Feuille 1.csv');

        self::assertSame('Inventaire Général CVVFCM - Feuille 1.csv', $file->name);
        self::assertSame(18, $file->rowCount);
        $rows = self::rows($file);
        self::assertSame(['MATERIEL', 'DOMAINE', 'EMPLACEMENT', 'REF/MARQUE', 'PRIX / UNITÉ', 'QTITÉ', 'PRIX TOTAL', 'ÉTAT', 'ANNÉE D\'ENTRÉE', 'ÂGE', 'ANNÉE DE SORTIE', 'COMMENTAIRES'], $rows[1]);
        self::assertSame(['Table Haute', 'MOBILIER', 'CLUB DE VOILE', '', '30,00 €', '2', '60,00 €', 'EN SERVICE', '04/06/2021', '5', '', 'table haute blanche n°4 et n°5'], $rows[2]);
        self::assertSame('TRIBORD / Ceinture de trapèze voile dinghy 100 bleu', $rows[16][3], 'A quoted cell on several lines is trimmed.');
        self::assertStringNotContainsString(',,,,,,,,,FALSE', $file->text);
    }

    public function testTheWetsuitInventoryKeepsOneRowPerWetsuit(): void
    {
        $file = CsvFile::read((string) file_get_contents(self::FIXTURES.'inventaire-combinaison-cvvfcm.csv'), 'inventaire.csv');

        self::assertSame(30, $file->rowCount);
        self::assertSame(['EFV8', 'bleu', 'Boreal', 'S', 'shorty', '?', '', '', '2020', 'MANQUANT', '', 'MANQUANT 2021,2022,2023,2024,2025'], self::rows($file)[2]);
    }

    public function testItReadsAWindows1252FileWithSemicolons(): void
    {
        $text = "MATERIEL;PRIX / UNITÉ;QTITÉ;ÉTAT\r\nTable Haute;30,00 €;2;EN SERVICE\r\n;;;FALSE\r\n";

        $file = CsvFile::read((string) mb_convert_encoding($text, 'Windows-1252', 'UTF-8'), 'inventaire.csv');

        self::assertSame(2, $file->rowCount);
        self::assertSame("MATERIEL,\"PRIX / UNITÉ\",QTITÉ,ÉTAT\n\"Table Haute\",\"30,00 €\",2,\"EN SERVICE\"\n", $file->text);
    }

    public function testItDropsTheByteOrderMark(): void
    {
        $file = CsvFile::read("\xEF\xBB\xBFNom,Quantité\nPlots,24\n", 'plots.csv');

        self::assertSame("Nom,Quantité\nPlots,24\n", $file->text);
    }

    public function testARowCountsWithTwoValues(): void
    {
        $file = CsvFile::read("Nom,Quantité,Prix\nPlots,,\n,,\"0,00 €\"\n , ,FALSE\nBouées,5,\n", 'plots.csv');

        self::assertSame([['Nom', 'Quantité', 'Prix'], ['Bouées', '5', '']], self::rows($file));
    }

    public function testItKeepsTheNameOfTheFileOnly(): void
    {
        self::assertSame('inventaire.csv', CsvFile::read("a,b\n", 'C:\\Users\\club\\inventaire.csv')->name);
    }

    public function testAFileHasAtMost500Rows(): void
    {
        $this->expectExceptionObject(ChatException::fileTooManyRows(CsvFile::MAX_ROWS));

        CsvFile::read(str_repeat("Plots,24\n", CsvFile::MAX_ROWS + 1), 'plots.csv');
    }

    public function testAFileOf500RowsIsAccepted(): void
    {
        self::assertSame(CsvFile::MAX_ROWS, CsvFile::read(str_repeat("Plots,24\n", CsvFile::MAX_ROWS).str_repeat(",FALSE\n", 100), 'plots.csv')->rowCount);
    }

    public function testAFileHasAtMost1Megabyte(): void
    {
        $this->expectExceptionObject(ChatException::fileTooLarge(CsvFile::MAX_BYTES));

        CsvFile::read(str_repeat(',', CsvFile::MAX_BYTES + 1), 'vide.csv');
    }

    public function testAFileNeedsARowThatCounts(): void
    {
        $this->expectExceptionCode(ChatException::FILE_UNREADABLE);

        CsvFile::read(",,FALSE\n,,\n", 'vide.csv');
    }

    /**
     * @return list<list<string>>
     */
    private static function rows(CsvFile $file): array
    {
        $stream = fopen('php://memory', 'w+') ?: throw new \RuntimeException('Cannot open a stream.');
        fwrite($stream, $file->text);
        rewind($stream);
        $rows = [];
        while (false !== $row = fgetcsv($stream, null, ',', '"', '')) {
            $rows[] = array_map(strval(...), $row);
        }
        fclose($stream);

        return $rows;
    }
}
