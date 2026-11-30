<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Validator\Constraints as Assert;

/** A phone number: digits, spaces and the signs a number is written with. @internal */
final class TelKind extends AbstractKind
{
    public function identifier(): string
    {
        return 'tel';
    }

    protected function formType(FormField $field): string
    {
        return TelType::class;
    }

    protected function constraints(FormField $field): array
    {
        return [new Assert\Regex('/^\+?[0-9][0-9 ().\/-]{3,29}$/', message: 'This is not a valid phone number.')];
    }

    public function describe(): array
    {
        return $this->description(40, 'phone');
    }
}
