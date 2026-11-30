<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldType\Form;

use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Core\MVC\Symfony\FieldType\View\ParameterProviderInterface;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;

/**
 * What the template of the field is told, in `parameters`, as the providers of Ibexa do for their fields (a relation says if its
 * destination is `available`): here, whether the form is `enabled`, that is, switched on for the site and with questions to answer.
 * Where the form is (the content, the version) is not this provider's to say: the block of the field has it (`content`, `versionInfo`).
 *
 * @internal
 */
final readonly class ViewParameterProvider implements ParameterProviderInterface
{
    public function __construct(private FormBuilderSettings $settings)
    {
    }

    /** @return array{enabled: bool} */
    public function getViewParameters(Field $field): array
    {
        $value = $field->value;
        $definition = $value instanceof Value ? $value->definition : null;

        return ['enabled' => $this->settings->enabled() && $definition !== null && !$definition->isEmpty()];
    }
}
