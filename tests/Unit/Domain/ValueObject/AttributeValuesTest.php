<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Model\AttributeType;
use App\Domain\ValueObject\AttributeChange;
use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\AttributeValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttributeValues::class)]
#[CoversClass(AttributeChange::class)]
final class AttributeValuesTest extends TestCase
{
    public function testANullValueRemovesTheAttribute(): void
    {
        $values = new AttributeValues()->with('b', 'Mercury')->with('a', 25);

        self::assertSame(['a' => 25, 'b' => 'Mercury'], $values->toArray());
        self::assertSame(['a' => 25], $values->with('b', null)->toArray());
        self::assertNull($values->get('c'));
    }

    public function testTheOrderOfTheKeysDoesNotMatter(): void
    {
        self::assertTrue(new AttributeValues(['a' => 1, 'b' => 2])->equals(new AttributeValues(['b' => 2, 'a' => 1])));
        self::assertFalse(new AttributeValues(['a' => 1])->equals(new AttributeValues(['a' => '1'])));
    }

    public function testARenameOrANewOrderChangesNothing(): void
    {
        $brand = AttributeDefinition::create('Marque', AttributeType::Text);
        $power = AttributeDefinition::create('Puissance', AttributeType::Number);

        $change = AttributeChange::between([$brand, $power], [
            new AttributeDefinition($power->id, 'Puissance (CV)', AttributeType::Number),
            new AttributeDefinition($brand->id, 'Marque du moteur', AttributeType::Text),
            AttributeDefinition::create('Bougies', AttributeType::Text),
        ]);

        self::assertTrue($change->isEmpty());
    }

    public function testItRemovesAndConvertsTheValuesAndCountsTheDroppedOnes(): void
    {
        $brand = AttributeDefinition::create('Marque', AttributeType::Text);
        $power = AttributeDefinition::create('Puissance', AttributeType::Text);
        $model = AttributeDefinition::create('Modèle', AttributeType::Text);
        $values = new AttributeValues([(string) $brand->id => 'Mercury', (string) $power->id => '25', (string) $model->id => '25CV EFI']);

        $change = AttributeChange::between([$brand, $power, $model], [
            new AttributeDefinition($power->id, 'Puissance', AttributeType::Number),
            new AttributeDefinition($model->id, 'Modèle', AttributeType::Number),
        ]);
        [$converted, $dropped] = $values->applying($change);

        self::assertSame([(string) $power->id => 25], $converted->toArray());
        self::assertSame(2, $dropped);
    }
}
