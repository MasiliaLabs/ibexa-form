<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Validator\Constraints as Assert;

/** A number, whole or not, optionally between a minimum and a maximum. @internal */
final class NumberKind extends AbstractKind
{
    public function identifier(): string
    {
        return 'number';
    }

    /** A whole number is an IntegerType (a number with decimals is refused), the rest a NumberType. */
    protected function formType(FormField $field): string
    {
        return ($field->settings['integer'] ?? false) === true ? IntegerType::class : NumberType::class;
    }

    protected function typeOptions(FormField $field): array
    {
        return $this->formType($field) === NumberType::class ? ['html5' => true, 'scale' => null] : [];
    }

    public function settingsConstraints(): Assert\Collection
    {
        $bound = [new Assert\Type(['int', 'float'])];

        return self::settingsOf([
            'min' => $bound,
            'max' => [...$bound, self::notBelow('min')],
            'integer' => new Assert\Type('bool'),
        ]);
    }

    protected function constraints(FormField $field): array
    {
        $min = $field->settings['min'] ?? null;
        $max = $field->settings['max'] ?? null;
        if (!is_numeric($min) && !is_numeric($max)) {
            return [];
        }

        return [new Assert\Range(min: is_numeric($min) ? $min + 0 : null, max: is_numeric($max) ? $max + 0 : null)];
    }

    protected function answerValue(mixed $data): mixed
    {
        // A float that is a whole number is kept whole (3, not 3.0).
        return is_float($data) && floor($data) === $data && abs($data) < PHP_INT_MAX ? (int) $data : $data;
    }

    public function describe(): array
    {
        return $this->description(60, 'dashboard', settings: [
            self::setting('min', 'number'),
            self::setting('max', 'number'),
            self::setting('integer', 'boolean', false),
        ]);
    }
}
