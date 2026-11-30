<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

/** One choice in a menu. @internal */
final class SelectKind extends AbstractChoiceKind
{
    public function identifier(): string
    {
        return 'select';
    }

    protected function expanded(): bool
    {
        return false;
    }

    protected function multiple(): bool
    {
        return false;
    }

    public function describe(): array
    {
        return $this->description(80, 'list', options: true);
    }
}
