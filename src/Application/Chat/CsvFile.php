<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Domain\Exception\ChatException;

/**
 * A CSV file that an admin attaches to a message of the chat, to import equipment (ADR 0024). The file of a
 * spreadsheet comes in UTF-8 or in Windows-1252, with a comma or a semicolon, and with many rows that hold only a
 * checkbox or a computed total. The text keeps the rows that count only, in UTF-8 with a comma.
 */
final readonly class CsvFile
{
    public const int MAX_BYTES = 1_000_000;
    public const int MAX_ROWS = 500;

    /**
     * @param string $text     the rows that count, in UTF-8, separated by commas
     * @param string $name     of the file on the computer of the user
     * @param int    $rowCount the number of rows that count, the header included
     */
    private function __construct(
        public string $text,
        public string $name,
        public int $rowCount,
    ) {
    }

    /**
     * @throws ChatException when the file is too large, has too many rows, or has no row that counts
     */
    public static function read(string $bytes, string $name): self
    {
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw ChatException::fileTooLarge(self::MAX_BYTES);
        }

        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }
        if (!mb_check_encoding($bytes, 'UTF-8')) {
            $bytes = mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }

        $rows = self::rows($bytes, self::separator($bytes));
        if ([] === $rows) {
            throw ChatException::fileUnreadable();
        }
        if (\count($rows) > self::MAX_ROWS) {
            throw ChatException::fileTooManyRows(self::MAX_ROWS);
        }

        $output = fopen('php://temp', 'w+') ?: throw new \RuntimeException('Cannot open a temporary stream.');
        try {
            foreach ($rows as $row) {
                fputcsv($output, $row, ',', '"', '');
            }
            rewind($output);
            $text = (string) stream_get_contents($output);
        } finally {
            fclose($output);
        }

        return new self($text, basename(str_replace('\\', '/', $name)), \count($rows));
    }

    /**
     * A row counts when at least two of its cells have a value: a row with only a checkbox ("FALSE") or a computed
     * total ("0,00 €") doesn't count.
     *
     * @param list<string> $row
     */
    private static function counts(array $row): bool
    {
        return \count(array_filter($row, static fn (string $cell): bool => '' !== $cell)) >= 2;
    }

    /**
     * The separator that gives the most cells to the first row that counts with one of them.
     *
     * @return ','|';'
     */
    private static function separator(string $text): string
    {
        $comma = self::rows($text, ',', 1)[0] ?? [];
        $semicolon = self::rows($text, ';', 1)[0] ?? [];

        return \count($semicolon) > \count($comma) ? ';' : ',';
    }

    /**
     * @param ','|';' $separator
     *
     * @return list<list<string>> the rows that count, with their cells trimmed
     */
    private static function rows(string $text, string $separator, ?int $limit = null): array
    {
        $input = fopen('php://temp', 'w+') ?: throw new \RuntimeException('Cannot open a temporary stream.');
        try {
            fwrite($input, $text);
            rewind($input);

            $rows = [];
            while (null === $limit || \count($rows) < $limit) {
                $row = fgetcsv($input, null, $separator, '"', '');
                if (false === $row) {
                    break;
                }
                $row = array_map(static fn (?string $cell): string => trim((string) $cell), $row);
                if (self::counts($row)) {
                    $rows[] = $row;
                }
            }

            return $rows;
        } finally {
            fclose($input);
        }
    }
}
