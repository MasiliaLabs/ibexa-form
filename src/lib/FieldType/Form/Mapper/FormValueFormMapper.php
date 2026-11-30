<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldType\Form\Mapper;

use Ibexa\Contracts\ContentForms\Data\Content\FieldData;
use Ibexa\Contracts\ContentForms\FieldType\FieldValueFormMapperInterface;
use Masilia\IbexaFormBuilder\Form\Type\FormDefinitionType;
use Symfony\Component\Form\FormInterface;

/**
 * The form of a content shows a field `masilia_form` with the builder, as the field `ibexa_matrix` shows its table: one child, `value`,
 * created by the form factory and not initialized by itself.
 *
 * @internal
 */
final class FormValueFormMapper implements FieldValueFormMapperInterface
{
    public function mapFieldValueForm(FormInterface $fieldForm, FieldData $data): void
    {
        $fieldDefinition = $data->getFieldDefinition();

        $fieldForm->add(
            $fieldForm->getConfig()->getFormFactory()->createBuilder()
                ->create('value', FormDefinitionType::class, [
                    'label' => $fieldDefinition->getName(),
                    'required' => $fieldDefinition->isRequired,
                ])
                ->setAutoInitialize(false)
                ->getForm(),
        );
    }
}
