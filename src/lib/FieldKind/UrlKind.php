<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\FieldKind;

use Masilia\Contracts\IbexaForm\Definition\FormField;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Validator\Constraints as Assert;

/** The address of a web page. Without a scheme, https is assumed. @internal */
final class UrlKind extends AbstractKind
{
    public function identifier(): string
    {
        return 'url';
    }

    protected function formType(FormField $field): string
    {
        return UrlType::class;
    }

    protected function typeOptions(FormField $field): array
    {
        return ['default_protocol' => 'https'];
    }

    protected function constraints(FormField $field): array
    {
        return [new Assert\Url(protocols: ['http', 'https'], requireTld: false), new Assert\Length(max: 2048)];
    }

    public function describe(): array
    {
        return $this->description(50, 'link');
    }
}
