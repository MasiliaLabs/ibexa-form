<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\FieldKind\FieldKind;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

/** The kinds are tried the way the visitor goes through them: a Symfony form is built from the question, a value is submitted. */
abstract class KindTestCase extends TestCase
{
    /** The Symfony form of a question, as the application builds it (validator and uploaded files included). */
    protected function build(FieldKind $kind, FormField $field): FormInterface
    {
        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addExtension(new HttpFoundationExtension())
            ->getFormFactory();
        $builder = $factory->createNamedBuilder('form', FormType::class);
        $kind->buildFormField($builder, $field, $field->id);

        return $builder->getForm();
    }

    protected function submit(FieldKind $kind, FormField $field, mixed $value): FormInterface
    {
        $form = $this->build($kind, $field);
        $form->submit([$field->id => $value]);

        return $form;
    }

    /** @return list<string> */
    protected function errors(FormInterface $form): array
    {
        $messages = [];
        foreach ($form->getErrors(true) as $error) {
            $messages[] = $error->getMessage();
        }

        return $messages;
    }

    /** @param array<string, mixed> $settings */
    protected function settingsErrors(FieldKind $kind, array $settings): int
    {
        $constraints = $kind->settingsConstraints();
        self::assertNotNull($constraints);

        return count(Validation::createValidator()->validate($settings, $constraints));
    }
}
