<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Form\Type;

use JsonException;
use Masilia\IbexaFormBuilder\FieldType\Form\Serializer\FormDefinitionNormalizer;
use Masilia\IbexaFormBuilder\FieldType\Form\Value;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The value of a field `masilia_form` in the form of a content: the definition as the JSON that the builder (a React app) reads and writes.
 * What the app does not touch is what is stored: the value comes back to the field type as the hash it knows, and the field type
 * validates it as it does any other, so a definition that is wrong is told to the editor by Ibexa when they publish.
 *
 * The name of the block is the one Ibexa gives to the form types of its field types (`ezplatform_fieldtype_<identifier>`).
 *
 * @internal
 */
final class FormDefinitionType extends AbstractType
{
    public const string BLOCK_PREFIX = 'ezplatform_fieldtype_masilia_form';

    public function __construct(private readonly FormDefinitionNormalizer $normalizer)
    {
    }

    public function getBlockPrefix(): string
    {
        return self::BLOCK_PREFIX;
    }

    public function getParent(): string
    {
        return HiddenType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // The data is a Value, the view data a string: Symfony must not deduce a class from the Value it is given.
        $resolver->setDefault('data_class', null);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new class($this->normalizer) implements DataTransformerInterface {
            public function __construct(private readonly FormDefinitionNormalizer $normalizer)
            {
            }

            /** @return string The JSON of the definition; nothing when there is no question yet */
            public function transform(mixed $value): string
            {
                if (!$value instanceof Value || $value->definition === null || $value->definition->isEmpty()) {
                    return '';
                }

                return json_encode($this->normalizer->normalize($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            public function reverseTransform(mixed $value): Value
            {
                if (!is_string($value) || trim($value) === '') {
                    return new Value();
                }

                try {
                    $hash = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException $e) {
                    throw new TransformationFailedException('The definition of the form is not JSON.', 0, $e);
                }
                if (!is_array($hash)) {
                    throw new TransformationFailedException('The definition of the form is not an object.');
                }

                return $this->normalizer->denormalize($hash, Value::class);
            }
        });
    }
}
