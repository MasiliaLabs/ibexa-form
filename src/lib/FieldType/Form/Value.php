<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldType\Form;

use Ibexa\Contracts\Core\FieldType\Value as ValueInterface;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;

/** The value of a field of the type `masilia_form`: the form the editor built, or nothing yet. */
final readonly class Value implements ValueInterface
{
    public function __construct(public ?FormDefinition $definition = null)
    {
    }

    /** What names the field in the content: the title of the first step, else the label of the button. */
    public function __toString(): string
    {
        if ($this->definition === null) {
            return '';
        }

        $title = $this->definition->steps[0]->title ?? '';

        return $title !== '' ? $title : $this->definition->submitLabel;
    }
}
