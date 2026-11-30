<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaFormBuilder\Definition;

/** What an editor builds: the value of a field of the type `masilia_form` (one definition by language of the content). */
final readonly class FormDefinition
{
    /** The version of the shape of the stored value: it goes up when the shape changes in a way a reader must know. */
    public const int SCHEMA = 1;

    /**
     * @param list<Step>      $steps
     * @param list<FormField> $fields The questions, in the order they are shown
     */
    public function __construct(
        public array $steps = [],
        public array $fields = [],
        public string $submitLabel = '',
        public Confirmation $confirmation = new Confirmation(),
        public Notifications $notifications = new Notifications(),
        public bool $store = true,
        public int $schema = self::SCHEMA,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->fields === [];
    }

    public function field(string $id): ?FormField
    {
        foreach ($this->fields as $field) {
            if ($field->id === $id) {
                return $field;
            }
        }

        return null;
    }

    /** @return list<FormField> */
    public function fieldsOf(string $stepId): array
    {
        return array_values(array_filter($this->fields, static fn (FormField $field): bool => $field->step === $stepId));
    }
}
