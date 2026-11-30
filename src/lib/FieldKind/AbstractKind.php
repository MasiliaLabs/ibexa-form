<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\FieldKind\FieldKind;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * What the kinds of question that the visitor answers have in common: a Symfony form field of one type, the label, the help and the
 * placeholder of the editor, "required" as a constraint, and the answer as a scalar.
 *
 * @internal
 */
abstract class AbstractKind implements FieldKind
{
    /** The translation domain of the labels and the help the editor typed: they are shown as they are. */
    private const false TRANSLATION_DOMAIN = false;

    /** @return class-string<\Symfony\Component\Form\FormTypeInterface> */
    abstract protected function formType(FormField $field): string;

    /**
     * The options of the Symfony form type that this kind sets.
     *
     * @return array<string, mixed>
     */
    protected function typeOptions(FormField $field): array
    {
        return [];
    }

    /**
     * The constraints of the answer, "required" apart.
     *
     * @return list<Constraint>
     */
    protected function constraints(FormField $field): array
    {
        return [];
    }

    protected function requiredConstraint(): Constraint
    {
        return new Assert\NotBlank();
    }

    public function isInput(): bool
    {
        return true;
    }

    public function settingsConstraints(): ?Assert\Collection
    {
        return null;
    }

    public function buildFormField(FormBuilderInterface $builder, FormField $field, string $name): void
    {
        $options = [
            'label' => $field->label,
            'required' => $field->required,
            'help' => $field->help !== '' ? $field->help : null,
            'translation_domain' => self::TRANSLATION_DOMAIN,
            'constraints' => [...($field->required ? [$this->requiredConstraint()] : []), ...$this->constraints($field)],
            'attr' => $field->placeholder !== '' ? ['placeholder' => $field->placeholder] : [],
        ];

        $builder->add($name, $this->formType($field), array_replace_recursive($options, $this->typeOptions($field)));
    }

    public function toAnswer(mixed $data, FormField $field): Answer
    {
        return new Answer($field->id, $field->kind, $field->label, $this->answerValue($data));
    }

    /** What is kept of the data of the form field: null when the visitor left it empty. */
    protected function answerValue(mixed $data): mixed
    {
        if (is_string($data)) {
            $data = trim($data);

            return $data === '' ? null : $data;
        }

        return $data;
    }

    /**
     * The common part of what describes a kind to the builder.
     *
     * @param list<array<string, mixed>> $settings
     *
     * @return array<string, mixed>
     */
    protected function description(int $position, string $icon, bool $options = false, array $settings = []): array
    {
        return [
            'label' => 'kind.'.$this->identifier().'.label',
            'icon' => $icon,
            'position' => $position,
            'input' => $this->isInput(),
            'options' => $options,
            'settings' => $settings,
        ];
    }

    /** @return array<string, mixed> One setting of a kind, for the builder: its name, its type, its default and its bounds */
    protected static function setting(string $name, string $type, mixed $default = null, int|float|null $min = null, int|float|null $max = null): array
    {
        return ['name' => $name, 'type' => $type, 'default' => $default, 'min' => $min, 'max' => $max];
    }

    /** @return list<Constraint> A whole number of a setting, within bounds */
    protected static function wholeNumber(int $min, int $max): array
    {
        return [new Assert\Type('int'), new Assert\Range(min: $min, max: $max)];
    }

    /** A setting that must not be lower than the setting named $sibling, when both are set (a maximum below a minimum). */
    protected static function notBelow(string $sibling): Assert\Callback
    {
        return new Assert\Callback(static function (mixed $value, ExecutionContextInterface $context) use ($sibling): void {
            $settings = $context->getRoot();
            $other = is_array($settings) ? ($settings[$sibling] ?? null) : null;

            if ($value !== null && $other !== null && $value < $other) {
                $context->buildViolation('This value must not be lower than the setting "%other%".')->setParameter('%other%', $sibling)->addViolation();
            }
        });
    }

    /** @param array<string, Constraint|list<Constraint>> $constraints The constraints of each setting */
    protected static function settingsOf(array $constraints): Assert\Collection
    {
        return new Assert\Collection(fields: $constraints, allowExtraFields: false, allowMissingFields: true);
    }

    /**
     * A setting that is a count or a length (zero allowed). A value out of range is brought back into it: the validation of the
     * settings has told the editor, this only keeps a form that was stored before from failing for the visitor.
     *
     * @return int<0, max>|null
     */
    protected static function countSetting(FormField $field, string $name, ?int $default = null): ?int
    {
        $value = $field->settings[$name] ?? $default;

        return is_numeric($value) ? max(0, (int) $value) : ($default === null ? null : max(0, $default));
    }

    /**
     * A setting that is a maximum (at least one).
     *
     * @return int<1, max>|null
     */
    protected static function limitSetting(FormField $field, string $name, ?int $default = null): ?int
    {
        $value = $field->settings[$name] ?? $default;

        return is_numeric($value) ? max(1, (int) $value) : ($default === null ? null : max(1, $default));
    }
}
