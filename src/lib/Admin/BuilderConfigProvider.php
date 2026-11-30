<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Admin;

use Ibexa\Contracts\AdminUi\UI\Config\ProviderInterface;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\FieldKind\FieldKindRegistry;

/**
 * What the builder knows of the kinds of question, from the kinds themselves: it reads it in the page as
 * `window.ibexa.adminUiConfig.masiliaFormBuilder`. A kind that a project adds shows in the builder with no work on the script.
 *
 * The labels are translation keys (the domain `masilia_ibexa_form_builder`, published to the scripts): the script translates them.
 *
 * @internal
 */
final readonly class BuilderConfigProvider implements ProviderInterface
{
    public function __construct(private FieldKindRegistry $kinds)
    {
    }

    /** @return array{schema: int, kinds: list<array<string, mixed>>} */
    public function getConfig(): array
    {
        $kinds = [];
        foreach ($this->kinds->all() as $identifier => $kind) {
            $kinds[] = ['id' => $identifier] + $kind->describe();
        }

        return ['schema' => FormDefinition::SCHEMA, 'kinds' => $kinds];
    }
}
