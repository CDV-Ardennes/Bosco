<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\CategoryException;
use App\Domain\Model\AttributeType;
use App\Domain\ValueObject\AttributeDefinition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttributeDefinition::class)]
final class AttributeDefinitionTest extends TestCase
{
    public function testItTrimsTheName(): void
    {
        $definition = AttributeDefinition::create('  Filtre à huile ', AttributeType::Text);

        self::assertSame('Filtre à huile', $definition->name);
        self::assertSame(AttributeType::Text, $definition->type);
    }

    public function testItRefusesAnEmptyName(): void
    {
        $this->expectExceptionObject(CategoryException::emptyAttributeName());

        AttributeDefinition::create('  ', AttributeType::Text);
    }

    public function testItRefusesANameThatIsTooLong(): void
    {
        $this->expectExceptionObject(CategoryException::attributeNameTooLong(AttributeDefinition::NAME_MAX_LENGTH));

        AttributeDefinition::create(str_repeat('a', AttributeDefinition::NAME_MAX_LENGTH + 1), AttributeType::Text);
    }

    public function testItGoesToAnArrayAndBack(): void
    {
        $definition = AttributeDefinition::create('Puissance (CV)', AttributeType::Number);

        self::assertEquals($definition, AttributeDefinition::fromArray($definition->toArray()));
        self::assertSame(['id' => (string) $definition->id, 'name' => 'Puissance (CV)', 'type' => 'number'], $definition->toArray());
    }
}
