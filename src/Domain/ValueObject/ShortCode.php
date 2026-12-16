<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;

/**
 * The short code of a unit, such as "7KQ2MX", in the short URL of its QR code (ADR 0029): 6 characters of the Crockford
 * base32 alphabet, in uppercase. The alphabet leaves out I, L, O and U, which a reader confuses with 1, 0 and V.
 */
final readonly class ShortCode
{
    private const string ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    public const int LENGTH = 6;
    public const string PATTERN = '[0-9A-HJKMNP-TV-Z]{6}';

    public function __construct(public private(set) string $value)
    {
        if (!preg_match('/^'.self::PATTERN.'$/', $value)) {
            throw new ValueObjectException($value, 'Invalid short code');
        }
    }

    public static function generate(): self
    {
        $value = '';
        for ($i = 0; $i < self::LENGTH; ++$i) {
            $value .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
        }

        return new self($value);
    }
}
