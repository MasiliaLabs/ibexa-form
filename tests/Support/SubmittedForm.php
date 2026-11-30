<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Support;

use Ibexa\ContentForms\Event\FormActionEvent;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\Definition\Step;
use Masilia\IbexaFormBuilder\Form\ActionDispatcher\SubmissionDispatcher;
use Masilia\IbexaFormBuilder\Form\FormContext;
use Masilia\IbexaFormBuilder\Form\SubmissionData;
use Symfony\Component\Form\FormInterface;

/** A form of the package that a visitor has filled and sent, with the event the processors are given for it. */
final class SubmittedForm
{
    public function __construct(
        public readonly FormInterface $form,
        public readonly SubmissionData $data,
        public readonly FormActionEvent $event,
    ) {
    }

    public static function definition(bool $store = true, ?FormDefinition $over = null): FormDefinition
    {
        return $over ?? new FormDefinition(
            [new Step('s1')],
            [
                new FormField('f_name', 'text', 's1', 'Name', required: true),
                new FormField('f_mail', 'email', 's1', 'E-mail'),
                new FormField('f_cv', 'file', 's1', 'CV'),
                new FormField('f_intro', 'paragraph', 's1', 'Read this.'),
            ],
            store: $store,
        );
    }

    /** @param array<string, mixed> $values What the visitor typed, by question; the honeypot and the token are added */
    public static function send(TestForms $forms, FormDefinition $definition, array $values, string $honeypot = ''): self
    {
        $context = new FormContext(42, 7, 'eng-GB', 3);
        $form = $forms->factory->create($definition, $context);
        $form->submit($values + ['_website' => $honeypot, '_token' => $forms->token()]);

        $data = SubmissionData::of($context, $definition);

        return new self($form, $data, new FormActionEvent($form, $data, SubmissionDispatcher::ACTION));
    }
}
