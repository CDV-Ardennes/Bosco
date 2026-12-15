<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\AttributeType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttributeType::class)]
final class AttributeTypeTest extends TestCase
{
    #[TestWith([AttributeType::Text, '  Mercury ', 'Mercury'])]
    #[TestWith([AttributeType::Text, 15, '15'])]
    #[TestWith([AttributeType::Number, '25', 25])]
    #[TestWith([AttributeType::Number, '12,5', 12.5])]
    #[TestWith([AttributeType::Number, '-0.75', -0.75])]
    #[TestWith([AttributeType::Number, 7, 7])]
    #[TestWith([AttributeType::Number, 2.5, 2.5])]
    #[TestWith([AttributeType::Date, '15/02/2025', '2025-02-15'])]
    #[TestWith([AttributeType::Date, '2025-02-15', '2025-02-15'])]
    #[TestWith([AttributeType::YesNo, 'Oui', true])]
    #[TestWith([AttributeType::YesNo, 'non', false])]
    #[TestWith([AttributeType::YesNo, 'TRUE', true])]
    #[TestWith([AttributeType::YesNo, '0', false])]
    #[TestWith([AttributeType::YesNo, false, false])]
    #[TestWith([AttributeType::Url, 'https://www.mercurymarine.com/fr', 'https://www.mercurymarine.com/fr'])]
    #[TestWith([AttributeType::Url, 'http://example.org', 'http://example.org'])]
    public function testItNormalizesAValidValue(AttributeType $type, mixed $value, string|int|float|bool $expected): void
    {
        self::assertSame($expected, $type->validValue($value));
    }

    public function testADateIsNormalizedFromADateObject(): void
    {
        self::assertSame('2025-02-15', AttributeType::Date->validValue(new \DateTimeImmutable('2025-02-15 10:30:00')));
    }

    #[TestWith([AttributeType::Text])]
    #[TestWith([AttributeType::Number])]
    #[TestWith([AttributeType::Date])]
    #[TestWith([AttributeType::YesNo])]
    #[TestWith([AttributeType::Url])]
    public function testAnEmptyValueIsNoValue(AttributeType $type): void
    {
        self::assertNull($type->validValue(null));
        self::assertNull($type->validValue(''));
        self::assertNull($type->validValue('   '));
    }

    #[TestWith([AttributeType::Number, '25 CV'])]
    #[TestWith([AttributeType::Number, '1,2,3'])]
    #[TestWith([AttributeType::Number, true])]
    #[TestWith([AttributeType::Date, '31/02/2025'])]
    #[TestWith([AttributeType::Date, '2025-13-01'])]
    #[TestWith([AttributeType::Date, 'demain'])]
    #[TestWith([AttributeType::YesNo, 'peut-être'])]
    #[TestWith([AttributeType::YesNo, 2])]
    #[TestWith([AttributeType::Url, 'www.example.org'])]
    #[TestWith([AttributeType::Url, 'ftp://example.org'])]
    #[TestWith([AttributeType::Url, 'javascript:alert(1)'])]
    #[TestWith([AttributeType::Text, true])]
    public function testItRefusesAValueOfTheWrongType(AttributeType $type, mixed $value): void
    {
        $this->expectException(ValueObjectException::class);

        $type->validValue($value);
    }

    public function testItRefusesATextThatIsTooLong(): void
    {
        $this->expectException(ValueObjectException::class);

        AttributeType::Text->validValue(str_repeat('a', AttributeType::TEXT_MAX_LENGTH + 1));
    }

    #[TestWith([AttributeType::Number, 12.5, '12,5'])]
    #[TestWith([AttributeType::Number, 25, '25'])]
    #[TestWith([AttributeType::Date, '2025-02-15', '15/02/2025'])]
    #[TestWith([AttributeType::YesNo, true, 'Oui'])]
    #[TestWith([AttributeType::YesNo, false, 'Non'])]
    #[TestWith([AttributeType::Url, 'https://example.org', 'https://example.org'])]
    #[TestWith([AttributeType::Text, 'Mercury', 'Mercury'])]
    public function testItWritesAValueAsItIsDisplayed(AttributeType $type, string|int|float|bool $value, string $expected): void
    {
        self::assertSame($expected, $type->toText($value));
    }

    /**
     * @return iterable<string, array{AttributeType, string|int|float|bool, AttributeType, string|int|float|bool|null}>
     */
    public static function conversions(): iterable
    {
        // To text: always kept, written as it is displayed.
        yield 'number to text' => [AttributeType::Number, 12.5, AttributeType::Text, '12,5'];
        yield 'date to text' => [AttributeType::Date, '2025-02-15', AttributeType::Text, '15/02/2025'];
        yield 'yes/no to text' => [AttributeType::YesNo, true, AttributeType::Text, 'Oui'];
        yield 'URL to text' => [AttributeType::Url, 'https://example.org', AttributeType::Text, 'https://example.org'];
        // To number: kept when the text is a number.
        yield 'text with a comma to number' => [AttributeType::Text, '12,5', AttributeType::Number, 12.5];
        yield 'text with a dot to number' => [AttributeType::Text, '12.5', AttributeType::Number, 12.5];
        yield 'integer text to number' => [AttributeType::Text, '25', AttributeType::Number, 25];
        yield 'other text to number' => [AttributeType::Text, '25 CV', AttributeType::Number, null];
        yield 'date to number' => [AttributeType::Date, '2025-02-15', AttributeType::Number, null];
        yield 'yes/no to number' => [AttributeType::YesNo, true, AttributeType::Number, null];
        yield 'URL to number' => [AttributeType::Url, 'https://example.org', AttributeType::Number, null];
        // To date: kept when the text is a date.
        yield 'French date text to date' => [AttributeType::Text, '15/02/2025', AttributeType::Date, '2025-02-15'];
        yield 'ISO date text to date' => [AttributeType::Text, '2025-02-15', AttributeType::Date, '2025-02-15'];
        yield 'other text to date' => [AttributeType::Text, 'février 2025', AttributeType::Date, null];
        yield 'number to date' => [AttributeType::Number, 2025, AttributeType::Date, null];
        yield 'yes/no to date' => [AttributeType::YesNo, false, AttributeType::Date, null];
        yield 'URL to date' => [AttributeType::Url, 'https://example.org', AttributeType::Date, null];
        // To yes/no: kept for « oui », « non », « true », « false », « 1 », « 0 ».
        yield 'oui to yes/no' => [AttributeType::Text, 'oui', AttributeType::YesNo, true];
        yield 'non to yes/no' => [AttributeType::Text, 'Non', AttributeType::YesNo, false];
        yield 'true to yes/no' => [AttributeType::Text, 'true', AttributeType::YesNo, true];
        yield 'false to yes/no' => [AttributeType::Text, 'false', AttributeType::YesNo, false];
        yield '1 to yes/no' => [AttributeType::Number, 1, AttributeType::YesNo, true];
        yield '0 to yes/no' => [AttributeType::Number, 0, AttributeType::YesNo, false];
        yield 'other text to yes/no' => [AttributeType::Text, 'peut-être', AttributeType::YesNo, null];
        yield 'date to yes/no' => [AttributeType::Date, '2025-02-15', AttributeType::YesNo, null];
        yield 'URL to yes/no' => [AttributeType::Url, 'https://example.org', AttributeType::YesNo, null];
        // To URL: kept when the text is a valid http or https URL.
        yield 'URL text to URL' => [AttributeType::Text, 'https://example.org/manuel.pdf', AttributeType::Url, 'https://example.org/manuel.pdf'];
        yield 'other text to URL' => [AttributeType::Text, 'example.org', AttributeType::Url, null];
        yield 'number to URL' => [AttributeType::Number, 25, AttributeType::Url, null];
        yield 'date to URL' => [AttributeType::Date, '2025-02-15', AttributeType::Url, null];
        yield 'yes/no to URL' => [AttributeType::YesNo, true, AttributeType::Url, null];
    }

    #[DataProvider('conversions')]
    public function testItConvertsAValueWhenItCanAndDropsItOtherwise(AttributeType $from, string|int|float|bool $value, AttributeType $to, string|int|float|bool|null $expected): void
    {
        self::assertSame($expected, $to->convert($value, $from));
    }

    public function testAConversionToTheSameTypeKeepsTheValue(): void
    {
        self::assertSame(12.5, AttributeType::Number->convert(12.5, AttributeType::Number));
    }
}
