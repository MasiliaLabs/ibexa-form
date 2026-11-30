<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;

/**
 * A question with choices the editor wrote: the values go in the form, the labels are shown as they are.
 *
 * @internal
 */
abstract class AbstractChoiceKind extends AbstractKind
{
    protected function formType(FormField $field): string
    {
        return ChoiceType::class;
    }

    /** Shown as a list of radio buttons or checkboxes rather than a menu. */
    abstract protected function expanded(): bool;

    abstract protected function multiple(): bool;

    protected function typeOptions(FormField $field): array
    {
        // The values stay strings: as the keys of an array "3" would become 3, and the answer would change its type.
        $values = [];
        $labels = [];
        foreach ($field->options as $option) {
            $values[] = $option['value'];
            $labels[$option['value']] = $option['label'];
        }

        $options = [
            'choices' => $values,
            'choice_label' => static fn (string $value): string => $labels[$value] ?? $value,
            'choice_translation_domain' => false,
            'expanded' => $this->expanded(),
            'multiple' => $this->multiple(),
        ];
        if (!$this->expanded() && !$this->multiple()) {
            $options['placeholder'] = $field->placeholder !== '' ? $field->placeholder : '';
        }

        return $options;
    }
}
