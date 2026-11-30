<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Symfony\Component\Validator\Constraints as Assert;

/** Several choices among checkboxes, optionally at least and at most so many. @internal */
final class CheckboxesKind extends AbstractChoiceKind
{
    public function identifier(): string
    {
        return 'checkboxes';
    }

    protected function expanded(): bool
    {
        return true;
    }

    protected function multiple(): bool
    {
        return true;
    }

    public function settingsConstraints(): Assert\Collection
    {
        return self::settingsOf([
            'min' => self::wholeNumber(0, 100),
            'max' => [...self::wholeNumber(1, 100), self::notBelow('min')],
        ]);
    }

    protected function constraints(FormField $field): array
    {
        $min = self::countSetting($field, 'min');
        $max = self::countSetting($field, 'max');

        return $min === null && $max === null ? [] : [new Assert\Count(min: $min, max: $max)];
    }

    protected function answerValue(mixed $data): mixed
    {
        return is_array($data) && $data !== [] ? array_values(array_map(strval(...), $data)) : null;
    }

    public function describe(): array
    {
        return $this->description(100, 'checkbox', options: true, settings: [
            self::setting('min', 'integer', null, 0, 100),
            self::setting('max', 'integer', null, 1, 100),
        ]);
    }
}
