<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\AttributeType;
use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\AttributeValues;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * One optional field per custom attribute of a category, in the order of the category, with the input of its type
 * (ADR 0027). The data is an array of values by attribute id; an empty field is a null value.
 *
 * AttributeType::validValue() checks each value, so the form and the domain share the rules.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class AttributeValuesType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $inherited = $options['inherited'];
        \assert(null === $inherited || $inherited instanceof AttributeValues);

        /** @var list<AttributeDefinition> $definitions */
        $definitions = $options['definitions'];
        foreach ($definitions as $definition) {
            $id = (string) $definition->id;
            $inheritedValue = $inherited?->get($id);
            $fieldOptions = [
                'label' => $definition->name,
                'translation_domain' => false,
                'required' => false,
                'property_path' => '['.$id.']',
                'constraints' => [new Callback(self::validator($definition->type))],
            ];
            if (null !== $inheritedValue) {
                // A unit with no value of its own shows the value of its equipment.
                // The label is the name of the attribute, so the field is not translated: the help is translated here.
                $fieldOptions['help'] = $this->translator->trans('equipment.unit.field.attribute_inherited', ['%value%' => $definition->type->toText($inheritedValue)]);
            }

            match ($definition->type) {
                AttributeType::Text => $builder->add($id, TextType::class, $fieldOptions + ['attr' => ['maxlength' => AttributeType::TEXT_MAX_LENGTH]]),
                AttributeType::Number => $builder->add($id, TextType::class, $fieldOptions + ['attr' => ['inputmode' => 'decimal']]),
                AttributeType::Date => $builder->add($id, DateType::class, $fieldOptions + ['input' => 'string', 'input_format' => 'Y-m-d']),
                AttributeType::YesNo => $builder->add($id, ChoiceType::class, $fieldOptions + [
                    'choices' => [$this->translator->trans('attribute_value.yes') => true, $this->translator->trans('attribute_value.no') => false],
                    'placeholder' => $this->translator->trans('attribute_value.none'),
                ]),
                AttributeType::Url => $builder->add($id, UrlType::class, $fieldOptions + ['default_protocol' => null]),
            };

            if (AttributeType::Number === $definition->type) {
                // A number shows with a comma as decimal separator, as the member types it.
                $builder->get($id)->addModelTransformer(new CallbackTransformer(
                    static fn (mixed $value): ?string => \is_int($value) || \is_float($value) ? AttributeType::Number->toText($value) : (\is_scalar($value) ? (string) $value : null),
                    static fn (mixed $value): mixed => $value,
                ));
            }
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => false,
            'required' => false,
            'definitions' => [],
            'inherited' => null,
            'empty_data' => [],
        ]);
        $resolver->setAllowedTypes('definitions', AttributeDefinition::class.'[]');
        $resolver->setAllowedTypes('inherited', ['null', AttributeValues::class]);
    }

    private static function validator(AttributeType $type): \Closure
    {
        return static function (mixed $value, ExecutionContextInterface $context) use ($type): void {
            try {
                $type->validValue($value);
            } catch (ValueObjectException $e) {
                $context->buildViolation($e->reason)->addViolation();
            }
        };
    }
}
