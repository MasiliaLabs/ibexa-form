<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Twig;

use Masilia\Contracts\IbexaFormBuilder\Definition\Confirmation;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\Definition\Notifications;
use Masilia\Contracts\IbexaFormBuilder\Definition\Step;
use Masilia\IbexaFormBuilder\Form\FormContext;
use Masilia\IbexaFormBuilder\Tests\Support\TestForms;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Translation\Loader\ArrayLoader as MessageLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFunction;

/**
 * The form of the admin view, rendered for real: the real form of the definition (the factory of the application), Symfony's rendering
 * of forms, the template of the package. What belongs to Ibexa is replaced by what the template needs of it: the form theme of the admin
 * (it puts `ibexa-input` on the inputs) and the component that lists details.
 */
final class PreviewTemplateTest extends TestCase
{
    private function render(FormDefinition $definition, ?object $target = null): string
    {
        $forms = new TestForms();
        $view = $forms->factory
            ->create($definition, new FormContext(42, 7, 'eng-GB', 3), ['disabled' => true, 'csrf_protection' => false])
            ->createView();

        $source = (string) file_get_contents(__DIR__.'/../../src/bundle/Resources/views/themes/admin/masilia_form/preview_form.html.twig');
        $twig = new Environment(new ChainLoader([
            new ArrayLoader([
                'preview_form.html.twig' => $source,
                '@ibexadesign/ui/form_fields.html.twig' => '{% extends "form_div_layout.html.twig" %}'
                    .'{% block form_widget_simple %}{% set attr = attr|merge({class: (attr.class|default("") ~ " ibexa-input")|trim}) %}{{ parent() }}{% endblock %}',
                '@ibexadesign/ui/component/details/details.html.twig' => '<dl data-headline="{{ headline }}">{% for item in items %}'
                    .'<dt>{{ item.label }}</dt><dd>{{ item.content_raw is defined ? item.content_raw|raw : item.content }}</dd>{% endfor %}</dl>',
            ]),
            new FilesystemLoader(__DIR__.'/../../vendor/symfony/twig-bridge/Resources/views/Form'),
        ]), ['autoescape' => 'html', 'strict_variables' => true]);

        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $renderer = new FormRenderer($engine);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => $renderer]));
        $twig->addExtension(new FormExtension());

        $translator = new Translator('en');
        $translator->addLoader('array', new MessageLoader());
        $translator->addResource('array', [
            'preview.step' => 'Step %number%',
            'preview.confirmation_page' => 'Sent to %link%',
            'preview.confirmation_location' => 'Sent to the page %id%',
            'preview.submit_default' => 'Send',
            'preview.nobody' => 'Nobody',
            'preview.previous' => 'Previous',
            'preview.next' => 'Next',
            'preview.progress' => 'Step %current% of %total%',
            'preview.switcher' => 'Steps of the form',
        ], 'en', 'masilia_ibexa_form_builder');
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addFunction(new TwigFunction('path', static fn (string $name, array $parameters = []): string => '/'.$name.'/'.implode('/', $parameters)));

        return $twig->render('preview_form.html.twig', [
            'form' => $view,
            'definition' => $definition,
            'content' => (object) ['id' => 42, 'contentInfo' => (object) ['mainLocationId' => 7]],
            'confirmation_target' => $target,
            'submissions_fragment' => 'the-fragment',
        ]);
    }

    private function definition(?Confirmation $confirmation = null, ?Notifications $notifications = null, bool $store = true, string $submit = ''): FormDefinition
    {
        return new FormDefinition(
            [new Step('s1', 'About you'), new Step('s2')],
            [
                new FormField('f_name', 'text', 's1', 'Full name', required: true),
                new FormField('f_mail', 'email', 's1', 'E-mail', help: 'We reply here.'),
                new FormField('f_intro', 'paragraph', 's2', 'Tell us more.'),
                new FormField('f_msg', 'textarea', 's2', 'Message'),
            ],
            $submit,
            $confirmation ?? new Confirmation(Confirmation::MESSAGE, 'Thank you!'),
            $notifications ?? new Notifications(['staff@example.org'], 'New message', 'f_mail', true),
            $store,
        );
    }

    public function testTheFormIsDrawnStepByStepInTheFormThemeOfTheAdminAndNothingCanBeSent(): void
    {
        $html = $this->render($this->definition());

        self::assertStringContainsString('About you', $html, 'a step with a title shows the title');
        self::assertStringContainsString('Step 2', $html, 'a step with none is numbered');
        self::assertStringNotContainsString('Step 1', $html);
        self::assertStringContainsString('Full name', $html);
        self::assertStringContainsString('We reply here.', $html);
        self::assertStringContainsString('Tell us more.', $html);
        self::assertMatchesRegularExpression('/<input[^>]*type="text"[^>]*class="ibexa-input"/', $html, 'the inputs have the class of the admin theme');
        self::assertSame(0, preg_match('/<input(?![^>]*disabled)[^>]*name="mf_42_7\[f_/', $html), 'every question is disabled');
        self::assertStringNotContainsString('_token', $html);
        self::assertStringNotContainsString('_website', $html, 'a preview has no honeypot');
        self::assertMatchesRegularExpression('/<button[^>]*type="button"[^>]*disabled/', $html);
        self::assertDoesNotMatchRegularExpression('/type="submit"/', $html);
    }

    public function testAFormWithOneStepJustSaysQuestionsAndTheSubmitLabelIsTheEditors(): void
    {
        $html = $this->render(new FormDefinition([new Step('s1')], [new FormField('f_name', 'text', 's1', 'Name')], 'Go!'));

        self::assertStringContainsString('preview.questions', $html);
        self::assertStringNotContainsString('Step 1', $html);
        self::assertStringContainsString('Go!', $html);
    }

    public function testTheTitleOfTheOnlyStepIsShown(): void
    {
        $html = $this->render(new FormDefinition([new Step('s1', 'Your details')], [new FormField('f_name', 'text', 's1', 'Name')]));

        self::assertStringContainsString('Your details', $html);
        self::assertStringNotContainsString('preview.questions', $html);
    }

    public function testTheSubmitLabelIsInTheConfigurationToo(): void
    {
        $html = $this->render($this->definition(submit: 'Go now'));

        self::assertStringContainsString('<dt>preview.submit_label</dt><dd>Go now</dd>', $html);
        self::assertStringContainsString('<dt>preview.submit_label</dt><dd>Send</dd>', $this->render($this->definition()), 'the default label of the button when the editor gave none');
    }

    public function testTheConfigurationIsBelowTheForm(): void
    {
        $html = $this->render($this->definition());

        self::assertGreaterThan(strpos($html, '</form>'), strpos($html, '<dl data-headline="preview.configuration"'));
        self::assertStringContainsString('Thank you!', $html);
        self::assertStringContainsString('staff@example.org', $html);
        self::assertStringContainsString('preview.copy', $html);
        self::assertStringContainsString('New message', $html);
        self::assertStringContainsString('<dd>E-mail</dd>', $html, 'the question the mail answers to is named by its label');
        self::assertStringContainsString('href="/ibexa.content.view/42/7#the-fragment"', $html, 'a link to the tab of the submissions');
    }

    public function testThePageOfTheConfirmationIsALinkToIt(): void
    {
        $target = (object) ['contentId' => 99, 'id' => 100, 'contentInfo' => (object) ['name' => 'Thanks <page>']];

        $html = $this->render($this->definition(new Confirmation(Confirmation::LOCATION, '', 100)), $target);

        self::assertStringContainsString('Sent to <a href="/ibexa.content.view/99/100">Thanks &lt;page&gt;</a>', $html);
    }

    public function testAPageTheEditorCannotReadIsNamedByItsId(): void
    {
        $html = $this->render($this->definition(new Confirmation(Confirmation::LOCATION, '', 100)));

        self::assertStringContainsString('Sent to the page 100', $html);
    }

    public function testAFormOfSeveralStepsHasASwitcherThatTheScriptShows(): void
    {
        $html = $this->render($this->definition());

        self::assertSame(1, preg_match_all('/data-masilia-preview-switcher hidden/', $html));
        self::assertSame(2, preg_match_all('/data-masilia-preview-goto="\d"/', $html), 'a button for each step');
        self::assertMatchesRegularExpression('/class="ibexa-tab-switcher__tab ibexa-tab-switcher__tab--active"\s+aria-selected="true"[^>]*data-masilia-preview-goto="0"/', $html, 'the first step is the active one');
        self::assertMatchesRegularExpression('/class="ibexa-tab-switcher__tab"\s+aria-selected="false"[^>]*data-masilia-preview-goto="1"/', $html);
        self::assertSame(2, preg_match_all('/<section data-masilia-preview-step role="tabpanel">/', $html), 'every step is on the page: the script hides the others');
        self::assertStringContainsString('aria-label="Steps of the form"', $html);
    }

    public function testTheButtonsFromOneStepToTheNextAreHiddenUntilTheScriptRunsThem(): void
    {
        $html = $this->render($this->definition());

        self::assertMatchesRegularExpression('/data-masilia-preview-previous hidden/', $html);
        self::assertMatchesRegularExpression('/data-masilia-preview-next hidden/', $html);
        self::assertMatchesRegularExpression('/data-masilia-preview-status hidden\s+data-template="Step __current__ of __total__"/', $html);
        self::assertMatchesRegularExpression('/<button type="button"[^>]*data-masilia-preview-submit disabled>/', $html, 'the submit button is there and is not hidden: without the script it is the end of the page');
        self::assertDoesNotMatchRegularExpression('/data-masilia-preview-submit hidden/', $html);
        self::assertDoesNotMatchRegularExpression('/<button(?![^>]*type="button")/', $html, 'nothing in the preview sends the form');
    }

    public function testAFormWithOneStepHasNeitherASwitcherNorButtonsToGoFromOneStepToTheNext(): void
    {
        $html = $this->render(new FormDefinition([new Step('s1', 'Your details')], [new FormField('f_name', 'text', 's1', 'Name')]));

        self::assertStringNotContainsString('data-masilia-preview-switcher', $html);
        self::assertStringNotContainsString('data-masilia-preview-goto', $html);
        self::assertStringNotContainsString('data-masilia-preview-previous', $html);
        self::assertStringNotContainsString('data-masilia-preview-next', $html);
        self::assertStringNotContainsString('role="tabpanel"', $html);
        self::assertStringContainsString('data-masilia-preview-submit', $html);
        self::assertSame(1, preg_match_all('/<section data-masilia-preview-step>/', $html));
    }

    public function testTheLabelOfAStepInTheSwitcherIsItsTitleOrItsNumber(): void
    {
        $html = $this->render($this->definition());

        self::assertMatchesRegularExpression('/title="About you" data-masilia-preview-goto="0">About you<\/button>/', $html);
        self::assertMatchesRegularExpression('/title="Step 2" data-masilia-preview-goto="1">Step 2<\/button>/', $html, 'a step with no title is numbered');
    }

    public function testTheFormAndItsConfigurationAreInOneBlockSoThatTheyShareItsWidth(): void
    {
        $html = $this->render($this->definition());

        self::assertStringStartsWith('<div class="masilia-form-preview" data-masilia-preview>', ltrim($html), 'the block is the whole of the preview');
        self::assertSame(1, preg_match_all('/class="masilia-form-preview"/', $html));
        self::assertLessThan(strrpos($html, '</div>'), strpos($html, '<dl data-headline="preview.configuration"'));
        // the block is closed once, at the very end: the configuration is inside it
        self::assertSame(substr_count($html, '<div'), substr_count($html, '</div>'), 'the divs are balanced');
        self::assertSame('</div>', substr(rtrim($html), -6));
    }

    public function testAFormThatIsOnlyMailedSaysItsSubmissionsAreNotKeptAndHasNoLinkToThem(): void
    {
        $html = $this->render($this->definition(notifications: new Notifications(), store: false));

        self::assertStringContainsString('preview.not_stored', $html);
        self::assertStringNotContainsString('the-fragment', $html);
        self::assertStringContainsString('Nobody', $html);
        self::assertStringNotContainsString('preview.reply_to', $html);
        self::assertStringNotContainsString('preview.subject', $html);
    }
}
