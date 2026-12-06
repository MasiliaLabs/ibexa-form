<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\FieldKind;

use Masilia\Contracts\IbexaForm\Definition\FormField;
use Masilia\Contracts\IbexaForm\Submission\Answer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;

/**
 * A question with choices the editor wrote: the values go in the form, the labels are shown as they are. The answer keeps the label that
 * the visitor read, as it keeps the text of the question: a value is the editor's own (the builder makes one for each choice and it
 * never changes), and what is listed, exported and mailed is a word a person understands, whatever the editor changes later.
 *
 * @internal
 */
abstract class AbstractChoiceKind extends AbstractKind
{
    protected function formType(FormField $field): string
    {
        return ChoiceType::class;
    }

    public function toAnswer(mixed $data, FormField $field): Answer
    {
        $answer = parent::toAnswer($data, $field);
        $labels = [];
        foreach ($field->options as $option) {
            $labels[$option['value']] = $option['label'];
        }
        $label = static fn (mixed $value): mixed => is_string($value) ? ($labels[$value] ?? $value) : $value;

        return new Answer(
            $answer->fieldId,
            $answer->kind,
            $answer->label,
            is_array($answer->value) ? array_map($label, $answer->value) : $label($answer->value),
        );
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
