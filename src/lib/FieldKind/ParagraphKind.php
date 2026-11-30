<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

use LogicException;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Symfony\Component\Form\FormBuilderInterface;

/** A text between the questions: its label is the text, and there is nothing to answer. @internal */
final class ParagraphKind extends AbstractKind
{
    public function identifier(): string
    {
        return 'paragraph';
    }

    public function isInput(): bool
    {
        return false;
    }

    protected function formType(FormField $field): string
    {
        throw new LogicException('A paragraph is not a field of the form.');
    }

    /** The template draws it from the definition: nothing is added to the Symfony form. */
    public function buildFormField(FormBuilderInterface $builder, FormField $field, string $name): void
    {
    }

    public function toAnswer(mixed $data, FormField $field): Answer
    {
        throw new LogicException('A paragraph has no answer.');
    }

    public function describe(): array
    {
        return $this->description(140, 'article');
    }
}
