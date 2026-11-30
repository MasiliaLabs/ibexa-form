<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Validator\Constraints as Assert;

/** A day, kept as `YYYY-MM-DD`, optionally between a first and a last day. @internal */
final class DateKind extends AbstractKind
{
    public function identifier(): string
    {
        return 'date';
    }

    protected function formType(FormField $field): string
    {
        return DateType::class;
    }

    public function settingsConstraints(): Assert\Collection
    {
        return self::settingsOf([
            'min' => new Assert\Date(),
            'max' => [new Assert\Date(), self::notBelow('min')],
        ]);
    }

    protected function typeOptions(FormField $field): array
    {
        return ['widget' => 'single_text', 'input' => 'string', 'html5' => true];
    }

    protected function constraints(FormField $field): array
    {
        $constraints = [];
        $min = $field->settings['min'] ?? null;
        $max = $field->settings['max'] ?? null;
        if (is_string($min) && $min !== '') {
            $constraints[] = new Assert\GreaterThanOrEqual($min);
        }
        if (is_string($max) && $max !== '') {
            $constraints[] = new Assert\LessThanOrEqual($max);
        }

        return $constraints;
    }

    public function describe(): array
    {
        return $this->description(70, 'calendar', settings: [
            self::setting('min', 'date'),
            self::setting('max', 'date'),
        ]);
    }
}
