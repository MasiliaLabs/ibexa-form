<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaFormBuilder\Definition;

/** One question (or one static text) of a form. The id never changes once the form is published: the answers are kept under it. */
final readonly class FormField
{
    /**
     * @param string                                    $id       Stable identifier of the question, unique in the form
     * @param string                                    $kind     Identifier of a {@see \Masilia\Contracts\IbexaFormBuilder\FieldKind\FieldKind}
     * @param string                                    $step     Id of the {@see Step} the question is in
     * @param list<array{value: string, label: string}> $options  The choices of a select, a radio or a list of checkboxes
     * @param array<string, mixed>                      $settings What the kind lets the editor set (maximum length, minimum, ...)
     */
    public function __construct(
        public string $id,
        public string $kind,
        public string $step,
        public string $label,
        public string $help = '',
        public string $placeholder = '',
        public bool $required = false,
        public array $options = [],
        public array $settings = [],
    ) {
    }
}
