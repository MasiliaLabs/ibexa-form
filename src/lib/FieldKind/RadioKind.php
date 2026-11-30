<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

/** One choice among radio buttons. @internal */
final class RadioKind extends AbstractChoiceKind
{
    public function identifier(): string
    {
        return 'radio';
    }

    protected function expanded(): bool
    {
        return true;
    }

    protected function multiple(): bool
    {
        return false;
    }

    public function describe(): array
    {
        return $this->description(90, 'radio-button', options: true);
    }
}
