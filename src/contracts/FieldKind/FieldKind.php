<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaFormBuilder\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A kind of question (a text, an e-mail address, a choice, a file...). A project adds one by implementing this interface in a
 * service: the bundle tags it with {@see self::TAG} (autoconfiguration), and the builder of the admin shows it in its palette.
 */
interface FieldKind
{
    public const string TAG = 'masilia_form.field_kind';

    /** The name the definitions use (`text`, `email`, `select`...). */
    public function identifier(): string;

    /** False for what the visitor does not answer (a static text). */
    public function isInput(): bool;

    /** What the editor may set in `FormField::$settings` for this kind; null when the kind has no settings. */
    public function settingsConstraints(): ?Assert\Collection;

    /** Adds the Symfony form field of the question, with its constraints, to the form that is being built. */
    public function buildFormField(FormBuilderInterface $builder, FormField $field, string $name): void;

    /** What is kept of the data the form field gave: the answer, with the label and the kind of the question as they are today. */
    public function toAnswer(mixed $data, FormField $field): Answer;

    /**
     * What the builder of the admin needs to show the kind: `label`, `icon`, the `settings` it offers with their type and default,
     * and whether it takes `options`.
     *
     * @return array<string, mixed>
     */
    public function describe(): array;
}
