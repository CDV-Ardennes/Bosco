<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\ValueObjectException;

/**
 * The type of a custom attribute of a category (ADR 0027). It checks the values and converts them when the type of the
 * attribute changes.
 *
 * The stored values: a string for text, URL and date (Y-m-d), an int or a float for number, a bool for yes/no.
 */
enum AttributeType: string
{
    case Text = 'text';
    case Number = 'number';
    case Date = 'date';
    case YesNo = 'yes_no';
    case Url = 'url';

    public const int TEXT_MAX_LENGTH = 255;

    private const array YES = ['oui', 'true', '1'];
    private const array NO = ['non', 'false', '0'];

    /**
     * Checks and normalizes a value. A text is trimmed. Null, an empty or blank text is no value.
     *
     * - number: an int, a float, or a text with a comma or a dot as decimal separator;
     * - date: a date, or a text in "dd/mm/yyyy" or "yyyy-mm-dd";
     * - yes/no: a bool, or « oui », « non », « true », « false », « 1 », « 0 », without regard to case;
     * - URL: a valid http or https URL.
     *
     * @throws ValueObjectException when the value doesn't match the type
     */
    public function validValue(mixed $value): string|int|float|bool|null
    {
        if (\is_string($value)) {
            $value = trim($value);
        }
        if (null === $value || '' === $value) {
            return null;
        }

        return match ($this) {
            self::Text => self::validText($value),
            self::Number => self::validNumber($value),
            self::Date => self::validDate($value),
            self::YesNo => self::validYesNo($value),
            self::Url => self::validUrl($value),
        };
    }

    /**
     * Writes a valid value as text: a number with a comma as decimal separator, a date in "dd/mm/yyyy", « Oui » or
     * « Non ». validValue() reads this text back.
     */
    public function toText(string|int|float|bool $value): string
    {
        return match ($this) {
            self::Number => str_replace('.', ',', (string) $value),
            self::Date => self::dateFromString((string) $value)?->format('d/m/Y') ?? (string) $value,
            self::YesNo => true === $value ? 'Oui' : 'Non',
            self::Text, self::Url => (string) $value,
        };
    }

    /**
     * Converts a valid value of the type $from to this type, through its text. Returns null when the text is not a
     * valid value of this type: the value is dropped.
     */
    public function convert(string|int|float|bool $value, self $from): string|int|float|bool|null
    {
        if ($from === $this) {
            return $value;
        }

        try {
            return $this->validValue($from->toText($value));
        } catch (ValueObjectException) {
            return null;
        }
    }

    private static function validText(mixed $value): string
    {
        if (!\is_string($value) && !\is_int($value) && !\is_float($value)) {
            throw new ValueObjectException(get_debug_type($value), 'A text value must be a string.');
        }
        $value = (string) $value;
        if (mb_strlen($value) > self::TEXT_MAX_LENGTH) {
            throw new ValueObjectException($value, \sprintf('A text value cannot be longer than %d characters.', self::TEXT_MAX_LENGTH));
        }

        return $value;
    }

    private static function validNumber(mixed $value): int|float
    {
        if (\is_int($value)) {
            return $value;
        }
        if (\is_float($value) && is_finite($value)) {
            return $value;
        }
        if (!\is_string($value) || 1 !== preg_match('/^[-+]?\d+(?:[.,]\d+)?$/', $value)) {
            throw new ValueObjectException(\is_string($value) ? $value : get_debug_type($value), 'Enter a number, such as 12 or 12,5.');
        }
        $value = str_replace(',', '.', $value);
        if (!str_contains($value, '.') && \is_int($int = filter_var($value, \FILTER_VALIDATE_INT))) {
            return $int;
        }

        return (float) $value;
    }

    private static function validDate(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        $date = \is_string($value) ? self::dateFromString($value) : null;
        if (null === $date) {
            throw new ValueObjectException(\is_string($value) ? $value : get_debug_type($value), 'Enter a date in the format dd/mm/yyyy.');
        }

        return $date->format('Y-m-d');
    }

    private static function dateFromString(string $value): ?\DateTimeImmutable
    {
        foreach (['!d/m/Y', '!Y-m-d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);
            // The round trip refuses the dates that PHP would shift, such as 31/02/2025.
            if (false !== $date && $date->format(substr($format, 1)) === $value) {
                return $date;
            }
        }

        return null;
    }

    private static function validYesNo(mixed $value): bool
    {
        if (\is_bool($value)) {
            return $value;
        }
        $text = mb_strtolower(trim((string) (\is_scalar($value) ? $value : '')));
        if (\in_array($text, self::YES, true)) {
            return true;
        }
        if (\in_array($text, self::NO, true)) {
            return false;
        }

        throw new ValueObjectException(\is_scalar($value) ? (string) $value : get_debug_type($value), 'Enter « oui » or « non ».');
    }

    private static function validUrl(mixed $value): string
    {
        if (!\is_string($value)) {
            throw new ValueObjectException(get_debug_type($value), 'A URL must be a string.');
        }
        $scheme = strtolower((string) parse_url($value, \PHP_URL_SCHEME));
        if (!\in_array($scheme, ['http', 'https'], true) || false === filter_var($value, \FILTER_VALIDATE_URL)) {
            throw new ValueObjectException($value, 'Enter a URL that starts with http:// or https://.');
        }
        if (mb_strlen($value) > self::TEXT_MAX_LENGTH) {
            throw new ValueObjectException($value, \sprintf('A URL cannot be longer than %d characters.', self::TEXT_MAX_LENGTH));
        }

        return $value;
    }
}
