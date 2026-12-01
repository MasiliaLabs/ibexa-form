<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Validator\Constraints as Assert;

/** Several lines of text. @internal */
final class TextareaKind extends AbstractKind
{
    public const int MAX_LENGTH = 10000;
    private const int DEFAULT_MAX_LENGTH = 5000;
    private const int DEFAULT_ROWS = 5;

    public function identifier(): string
    {
        return 'textarea';
    }

    protected function formType(FormField $field): string
    {
        return TextareaType::class;
    }

    public function settingsConstraints(): Assert\Collection
    {
        return self::settingsOf([
            'minLength' => self::wholeNumber(0, self::MAX_LENGTH),
            'maxLength' => [...self::wholeNumber(1, self::MAX_LENGTH), self::notBelow('minLength')],
            'rows' => self::wholeNumber(2, 20),
        ]);
    }

    protected function typeOptions(FormField $field): array
    {
        return ['attr' => ['rows' => self::limitSetting($field, 'rows', self::DEFAULT_ROWS), 'maxlength' => self::limitSetting($field, 'maxLength', self::DEFAULT_MAX_LENGTH)]];
    }

    protected function constraints(FormField $field): array
    {
        return [new Assert\Length(min: self::countSetting($field, 'minLength'), max: self::limitSetting($field, 'maxLength', self::DEFAULT_MAX_LENGTH))];
    }

    public function describe(): array
    {
        return $this->description(20, 'align-text-left', settings: [
            self::setting('minLength', 'integer', null, 0, self::MAX_LENGTH),
            self::setting('maxLength', 'integer', self::DEFAULT_MAX_LENGTH, 1, self::MAX_LENGTH),
            self::setting('rows', 'integer', self::DEFAULT_ROWS, 2, 20),
        ]);
    }
}
