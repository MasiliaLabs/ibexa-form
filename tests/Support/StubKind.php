<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Support;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\FieldKind\FieldKind;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** A kind for the tests: it only has a name, and settings when asked for. */
final class StubKind implements FieldKind
{
    public function __construct(private readonly string $identifier, private readonly ?Assert\Collection $settings = null, private readonly bool $options = false)
    {
    }

    public function identifier(): string
    {
        return $this->identifier;
    }

    public function isInput(): bool
    {
        return true;
    }

    public function settingsConstraints(): ?Assert\Collection
    {
        return $this->settings;
    }

    public function buildFormField(FormBuilderInterface $builder, FormField $field, string $name): void
    {
    }

    public function toAnswer(mixed $data, FormField $field): Answer
    {
        return new Answer($field->id, $field->kind, $field->label, $data);
    }

    public function describe(): array
    {
        return ['label' => $this->identifier, 'options' => $this->options];
    }
}
