<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Form;

use Ibexa\Contracts\Core\Repository\Values\ValueObject;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;

/**
 * What the processors of a submission are given beside the form: the place of the form and the definition it was built from.
 * (Ibexa's action dispatchers take a value object as data.)
 *
 * @property FormContext    $context
 * @property FormDefinition $definition
 *
 * @internal
 */
final class SubmissionData extends ValueObject
{
    protected FormContext $context;
    protected FormDefinition $definition;

    public static function of(FormContext $context, FormDefinition $definition): self
    {
        return new self(['context' => $context, 'definition' => $definition]);
    }
}
