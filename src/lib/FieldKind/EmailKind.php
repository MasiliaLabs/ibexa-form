<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Validator\Constraints as Assert;

/** An e-mail address. @internal */
final class EmailKind extends AbstractKind
{
    public function identifier(): string
    {
        return 'email';
    }

    protected function formType(FormField $field): string
    {
        return EmailType::class;
    }

    protected function constraints(FormField $field): array
    {
        return [new Assert\Email(mode: Assert\Email::VALIDATION_MODE_HTML5), new Assert\Length(max: 255)];
    }

    public function describe(): array
    {
        return $this->description(30, 'mail');
    }
}
