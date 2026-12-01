<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Validator\Constraints as Assert;

/** A value the editor sets and the visitor does not see (the origin of a campaign, say). The visitor can change it: it is no proof. @internal */
final class HiddenKind extends AbstractKind
{
    public function identifier(): string
    {
        return 'hidden';
    }

    protected function formType(FormField $field): string
    {
        return HiddenType::class;
    }

    public function settingsConstraints(): Assert\Collection
    {
        return self::settingsOf(['value' => [new Assert\Type('string'), new Assert\Length(max: 255)]]);
    }

    protected function typeOptions(FormField $field): array
    {
        $value = $field->settings['value'] ?? '';

        return ['data' => is_string($value) ? $value : ''];
    }

    protected function constraints(FormField $field): array
    {
        return [new Assert\Length(max: 255)];
    }

    public function describe(): array
    {
        return $this->description(130, 'form-input-hidden', settings: [self::setting('value', 'string', '')]);
    }
}
