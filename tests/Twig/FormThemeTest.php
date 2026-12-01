<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Twig;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\Definition\Step;
use Masilia\IbexaFormBuilder\Form\FormContext;
use Masilia\IbexaFormBuilder\Tests\Support\TestForms;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\FormView;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFunction;

/**
 * The form of the front office, rendered for real: the real form of a definition, Symfony's rendering of forms, the form theme of the
 * package and the template of the form. What the style needs of the markup (a single checkbox with its label after it, the choices of
 * a list one by one) is checked here, since a stylesheet cannot do it.
 */
final class FormThemeTest extends TestCase
{
    private const VIEWS = __DIR__.'/../../src/bundle/Resources/views/themes/standard/masilia_form/';

    private function definition(): FormDefinition
    {
        return new FormDefinition(
            [new Step('s1', 'About you'), new Step('s2')],
            [
                new FormField('f_name', 'text', 's1', 'Full name', required: true),
                new FormField('f_channel', 'radio', 's1', 'How should we answer?', options: [['value' => 'mail', 'label' => 'By e-mail'], ['value' => 'phone', 'label' => 'By phone']]),
                new FormField('f_interests', 'checkboxes', 's2', 'Interests', options: [['value' => 'a', 'label' => 'Climate'], ['value' => 'b', 'label' => 'Energy'], ['value' => 'c', 'label' => 'Trade']]),
                new FormField('f_consent', 'checkbox', 's2', 'I agree to be contacted', help: 'Only for this request.', required: true),
            ],
        );
    }

    private function view(): FormView
    {
        return (new TestForms())->factory->create($this->definition(), new FormContext(42, 7, 'eng-GB', 3))->createView();
    }

    private function twig(): Environment
    {
        $twig = new Environment(new ChainLoader([
            new ArrayLoader([
                '@ibexadesign/masilia_form/form_theme.html.twig' => (string) file_get_contents(self::VIEWS.'form_theme.html.twig'),
                '@ibexadesign/masilia_form/form.html.twig' => (string) file_get_contents(self::VIEWS.'form.html.twig'),
                '@ibexadesign/masilia_form/confirmation.html.twig' => (string) file_get_contents(self::VIEWS.'confirmation.html.twig'),
            ]),
            new FilesystemLoader(__DIR__.'/../../vendor/symfony/twig-bridge/Resources/views/Form'),
        ]), ['autoescape' => 'html', 'strict_variables' => true]);

        $renderer = new FormRenderer(new TwigRendererEngine(['@ibexadesign/masilia_form/form_theme.html.twig'], $twig));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => $renderer]));
        $twig->addExtension(new FormExtension());
        $twig->addExtension(new TranslationExtension(new Translator('en')));
        $twig->addFunction(new TwigFunction('asset', static fn (string $path): string => '/'.$path));

        return $twig;
    }

    private function row(string $name): string
    {
        $twig = $this->twig();

        return $twig->createTemplate('{{ form_row(form.'.$name.') }}')->render(['form' => $this->view()]);
    }

    public function testASingleCheckboxHasItsBoxBeforeItsLabelAndIsMarkedAsOne(): void
    {
        $html = $this->row('f_consent');

        self::assertStringContainsString('class="masilia-form__row masilia-form__row--check"', $html);
        self::assertLessThan(strpos($html, '<label'), strpos($html, '<input type="checkbox"'), 'the box comes first, the label is by its side');
        self::assertStringContainsString('Only for this request.', $html);
    }

    public function testTheLabelOfARequiredQuestionKeepsItsRequiredClassForTheMark(): void
    {
        self::assertMatchesRegularExpression('/<label[^>]*class="required"[^>]*>Full name<\/label>/', $this->row('f_name'));
    }

    public function testAnOrdinaryRowIsNotMarkedAsACheckbox(): void
    {
        $html = $this->row('f_name');

        self::assertStringNotContainsString('masilia-form__row--check', $html);
        self::assertLessThan(strpos($html, '<input'), strpos($html, '<label'), 'the label of a field is above it');
    }

    public function testTheChoicesOfAListAreInOneContainerAndEachBoxIsWithItsLabel(): void
    {
        $html = $this->row('f_interests');

        self::assertSame(1, substr_count($html, 'masilia-form__choices'));
        self::assertSame(3, substr_count($html, '<div class="masilia-form__choice">'));
        self::assertMatchesRegularExpression('/<div class="masilia-form__choice"><input type="checkbox"[^>]*value="a"[^>]*\/><label[^>]*>Climate<\/label><\/div>/', $html);
        self::assertStringNotContainsString('masilia-form__row--check', $html, 'a list of boxes is not a single checkbox');
    }

    public function testTheOptionsOfARequiredRadioAreNotMarkedAsRequiredOneByOne(): void
    {
        $definition = new FormDefinition(
            [new Step('s1')],
            [new FormField('f_channel', 'radio', 's1', 'How should we answer?', required: true, options: [['value' => 'mail', 'label' => 'By e-mail'], ['value' => 'phone', 'label' => 'By phone']])],
        );
        $view = (new TestForms())->factory->create($definition, new FormContext(42, 7, 'eng-GB', 3))->createView();

        $html = $this->twig()->createTemplate('{{ form_row(form.f_channel) }}')->render(['form' => $view]);

        self::assertMatchesRegularExpression('/<label[^>]*class="required"[^>]*>How should we answer\?<\/label>/', $html, 'the question is marked');
        self::assertSame(1, substr_count($html, 'class="required"'), 'the question, not each of its options');
    }

    public function testTheRadioButtonsAreWrappedOneByOneToo(): void
    {
        $html = $this->row('f_channel');

        self::assertSame(1, substr_count($html, 'masilia-form__choices'));
        self::assertGreaterThanOrEqual(2, substr_count($html, '<div class="masilia-form__choice">'));
        self::assertStringContainsString('By e-mail', $html);
    }

    /** @return array<string, array{bool}> */
    public static function states(): array
    {
        return ['the form' => [false], 'once it is sent' => [true]];
    }

    #[DataProvider('states')]
    public function testTheTemplateLinksTheStylesheetOfThePackageInBothStates(bool $sent): void
    {
        $html = $this->twig()->render('@ibexadesign/masilia_form/form.html.twig', [
            'form' => $this->view(),
            'definition' => $this->definition(),
            'anchor' => 'masilia-form-42-7',
            'theme' => '@ibexadesign/masilia_form/form_theme.html.twig',
            'sent' => $sent,
        ]);

        self::assertSame(1, substr_count($html, '<link rel="stylesheet" href="/bundles/masiliaibexaformbuilder/front/masilia-form.css">'));
        self::assertStringContainsString('<div class="masilia-form-wrapper" id="masilia-form-42-7">', $html);
        self::assertSame($sent, str_contains($html, 'masilia-form__confirmation'));
    }
}
