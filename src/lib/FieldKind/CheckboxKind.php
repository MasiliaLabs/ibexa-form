<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;

/** One box: an acceptance, a consent. When it is required, it has to be checked. @internal */
final class CheckboxKind extends AbstractKind
{
    public function identifier(): string
    {
        return 'checkbox';
    }

    protected function formType(FormField $field): string
    {
        return CheckboxType::class;
    }

    protected function requiredConstraint(): Constraint
    {
        return new Assert\IsTrue(message: 'This box must be checked.');
    }

    protected function answerValue(mixed $data): mixed
    {
        return $data === true;
    }

    public function describe(): array
    {
        return $this->description(110, 'approved');
    }
}
