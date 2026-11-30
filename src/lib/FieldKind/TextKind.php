<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints as Assert;

/** A line of text. @internal */
final class TextKind extends AbstractKind
{
    public const int MAX_LENGTH = 1000;
    private const int DEFAULT_MAX_LENGTH = 255;

    public function identifier(): string
    {
        return 'text';
    }

    protected function formType(FormField $field): string
    {
        return TextType::class;
    }

    public function settingsConstraints(): Assert\Collection
    {
        return self::settingsOf([
            'minLength' => self::wholeNumber(0, self::MAX_LENGTH),
            'maxLength' => [...self::wholeNumber(1, self::MAX_LENGTH), self::notBelow('minLength')],
        ]);
    }

    protected function typeOptions(FormField $field): array
    {
        return ['attr' => ['maxlength' => self::limitSetting($field, 'maxLength', self::DEFAULT_MAX_LENGTH)]];
    }

    protected function constraints(FormField $field): array
    {
        return [new Assert\Length(min: self::countSetting($field, 'minLength'), max: self::limitSetting($field, 'maxLength', self::DEFAULT_MAX_LENGTH))];
    }

    public function describe(): array
    {
        return $this->description(10, 'edit', settings: [
            self::setting('minLength', 'integer', null, 0, self::MAX_LENGTH),
            self::setting('maxLength', 'integer', self::DEFAULT_MAX_LENGTH, 1, self::MAX_LENGTH),
        ]);
    }
}
