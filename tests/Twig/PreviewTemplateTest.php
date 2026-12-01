<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Twig;

use Masilia\Contracts\IbexaFormBuilder\Definition\Confirmation;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\Definition\Notifications;
use Masilia\Contracts\IbexaFormBuilder\Definition\Step;
use Masilia\IbexaFormBuilder\FieldType\Form\Value;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\ArrayLoader as MessageLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/** The view of the field in the admin: read only, drawn for real from a definition (the base template of Ibexa's fields is a stub). */
final class PreviewTemplateTest extends TestCase
{
    private function render(?FormDefinition $definition): string
    {
        $source = (string) file_get_contents(__DIR__.'/../../src/bundle/Resources/views/themes/admin/masilia_form/preview.html.twig');
        $twig = new Environment(new ArrayLoader([
            'preview.html.twig' => $source,
            '@IbexaCore/content_fields.html.twig' => '{% block field_attributes %}class="{{ attr.class|default("") }}"{% endblock %}',
        ]), ['autoescape' => 'html']);

        $translator = new Translator('en');
        $translator->addLoader('array', new MessageLoader());
        $translator->addResource('array', [
            'kind.text.label' => 'Short text', 'kind.select.label' => 'Menu',
            'preview.questions' => 'Questions', 'preview.step' => 'Step %number%', 'preview.yes' => 'Yes',
            'preview.empty' => 'No question yet', 'preview.nobody' => 'Nobody', 'preview.stored' => 'Kept',
            'preview.confirmation_default' => 'Default thanks',
        ], 'en', 'masilia_ibexa_form_builder');
        $twig->addExtension(new TranslationExtension($translator));

        return $twig->createTemplate('{% extends "preview.html.twig" %}{% block content %}{{ block("masilia_form_field") }}{% endblock %}')
            ->renderBlock('masilia_form_field', ['field' => (object) ['value' => new Value($definition)], 'attr' => []]);
    }

    public function testAFormWithStepsIsListedStepByStepWithoutBeingDrawn(): void
    {
        $html = $this->render(new FormDefinition(
            [new Step('s1', 'About you'), new Step('s2')],
            [
                new FormField('f_name', 'text', 's1', 'Full name', required: true),
                new FormField('f_topic', 'select', 's2', 'Topic', options: [['value' => 'a', 'label' => 'Press'], ['value' => 'b', 'label' => 'Other']]),
            ],
            notifications: new Notifications(),
            confirmation: new Confirmation(),
        ));

        self::assertStringContainsString('Step 1 : About you', $html);
        self::assertStringContainsString('Step 2', $html);
        self::assertStringContainsString('Full name', $html);
        self::assertStringContainsString('Short text', $html);
        self::assertStringContainsString('Press, Other', $html);
        self::assertStringContainsString('Nobody', $html);
        self::assertStringContainsString('Default thanks', $html);
        self::assertStringNotContainsString('<form', $html, 'a live form would let the editor send a submission from the admin');
        self::assertStringNotContainsString('<input', $html);
    }

    public function testAFormWithOneStepJustSaysQuestions(): void
    {
        $html = $this->render(new FormDefinition([new Step('s1')], [new FormField('f_name', 'text', 's1', 'Name')]));

        self::assertStringContainsString('Questions', $html);
        self::assertStringNotContainsString('Step 1', $html);
    }

    public function testAnEmptyFormSaysSo(): void
    {
        self::assertStringContainsString('No question yet', $this->render(new FormDefinition()));
        self::assertStringContainsString('No question yet', $this->render(null));
    }
}
