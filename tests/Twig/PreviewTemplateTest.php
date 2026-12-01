<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Twig;

use Masilia\Contracts\IbexaFormBuilder\Definition\Confirmation;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\Definition\Notifications;
use Masilia\Contracts\IbexaFormBuilder\Definition\Step;
use Masilia\IbexaFormBuilder\Form\FormContext;
use Masilia\IbexaFormBuilder\Tests\Support\AdminTemplates;
use Masilia\IbexaFormBuilder\Tests\Support\TestForms;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * The form of the admin view, rendered for real: the real form of the definition (the factory of the application), Symfony's rendering
 * of forms, the template of the package, and the real components of the admin of Ibexa (ibexa/admin-ui is in the vendor of the package:
 * its details, its table header), with the real texts of the package. What is replaced is what belongs to the application: the form theme
 * of the admin (it puts `ibexa-input` on the inputs) and the functions and filters of the kernel.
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
        $components = new FilesystemLoader();
        $components->addPath(__DIR__.'/../../vendor/ibexa/admin-ui/src/bundle/Resources/views/themes/admin', 'ibexadesign');
        $twig = new Environment(new ChainLoader([
            new ArrayLoader([
                'preview_form.html.twig' => $source,
                '@ibexadesign/ui/form_fields.html.twig' => '{% extends "form_div_layout.html.twig" %}'
                    .'{% block form_widget_simple %}{% set attr = attr|merge({class: (attr.class|default("") ~ " ibexa-input")|trim}) %}{{ parent() }}{% endblock %}',
            ]),
            new FilesystemLoader(__DIR__.'/../../vendor/symfony/twig-bridge/Resources/views/Form'),
            $components,
        ]), ['autoescape' => 'html', 'strict_variables' => true]);

        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $renderer = new FormRenderer($engine);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => $renderer]));
        $twig->addExtension(new FormExtension());

        $translator = new Translator('en');
        $translator->addLoader('xlf', new XliffFileLoader());
        $translator->addResource('xlf', __DIR__.'/../../src/bundle/Resources/translations/masilia_ibexa_form_builder.en.xlf', 'en', 'masilia_ibexa_form_builder');
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addFunction(new TwigFunction('path', static fn (string $name, array $parameters = []): string => '/'.$name.'/'.implode('/', $parameters)));
        $twig->addFunction(new TwigFunction('ibexa_icon_path', static fn (string $name): string => '/icons.svg#'.$name));
        $twig->addFilter(new TwigFilter('desc', static fn (string $text): string => $text));

        return $twig->render('preview_form.html.twig', [
            'form' => $view,
            'definition' => $definition,
            'content' => (object) ['id' => 42, 'contentInfo' => (object) ['mainLocationId' => 7]],
            'confirmation_target' => $target,
            'submissions_fragment' => 'the-fragment',
        ]);
    }

    /**
     * The blocks of details under the form, as the page shows them.
     *
     * @return list<array{headline: string, items: array<string, string>}>
     */
    private function sections(string $html): array
    {
        $dom = AdminTemplates::dom($html);
        $sections = [];
        foreach ($dom->query('//div['.AdminTemplates::cls('ibexa-details').']') ?: [] as $block) {
            $items = [];
            foreach ($dom->query('.//div['.AdminTemplates::cls('ibexa-details__item').']', $block) ?: [] as $item) {
                $label = $dom->query('.//div['.AdminTemplates::cls('ibexa-details__item-label').']', $item)->item(0)?->textContent ?? '';
                $content = $dom->query('.//div['.AdminTemplates::cls('ibexa-details__item-content').']', $item)->item(0)?->textContent ?? '';
                $items[trim($label)] = trim((string) preg_replace('/\s+/', ' ', $content));
            }
            $sections[] = [
                'headline' => trim($dom->query('.//div['.AdminTemplates::cls('ibexa-table-header__headline').']', $block)->item(0)?->textContent ?? ''),
                'items' => $items,
            ];
        }

        return $sections;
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

    public function testTheTitleOfAStepIsTheHeaderOfABlockOfTheAdmin(): void
    {
        $dom = AdminTemplates::dom($this->render($this->definition()));

        $headlines = [];
        foreach ($dom->query('//section[@data-masilia-preview-step]//div['.AdminTemplates::cls('ibexa-table-header__headline').']') ?: [] as $headline) {
            $headlines[] = trim($headline->textContent);
        }

        self::assertSame(['About you', 'Step 2'], $headlines, 'the header of the components of Ibexa, as the pages of the list have; no bare heading');
        self::assertSame(0, $dom->query('//h5')->length);
    }

    public function testAFormWithOneStepJustSaysQuestionsAndTheSubmitLabelIsTheEditors(): void
    {
        $html = $this->render(new FormDefinition([new Step('s1')], [new FormField('f_name', 'text', 's1', 'Name')], 'Go!'));

        self::assertStringContainsString('Questions', $html);
        self::assertStringNotContainsString('Step 1', $html);
        self::assertStringContainsString('Go!', $html);
    }

    public function testTheTitleOfTheOnlyStepIsShown(): void
    {
        $html = $this->render(new FormDefinition([new Step('s1', 'Your details')], [new FormField('f_name', 'text', 's1', 'Name')]));

        self::assertStringContainsString('Your details', $html);
        self::assertStringNotContainsString('Questions', $html);
    }

    public function testTheConfigurationIsThreeBlocksOfDetailsLikeTheDetailsTabOfIbexa(): void
    {
        $html = $this->render($this->definition());
        $dom = AdminTemplates::dom($html);

        self::assertSame(['Sending', 'Notifications', 'Submissions'], array_column($this->sections($html), 'headline'));
        self::assertSame(0, $dom->query('//div['.AdminTemplates::cls('ibexa-details__item--inline').']')->length, 'the inline mode takes the style of the labels away');
        self::assertSame(0, $dom->query('//div['.AdminTemplates::cls('ibexa-details__items--vertical').']')->length);
        $items = $dom->query('//div['.AdminTemplates::cls('ibexa-details__item').']');
        self::assertSame(7, $items->length);
        self::assertSame(7, $dom->query('//div['.AdminTemplates::cls('ibexa-details__item-label').']['.AdminTemplates::cls('ibexa-label').']')->length, 'each label is the small grey one, above its value');
        self::assertGreaterThan(strpos($html, '</form>'), strpos($html, 'ibexa-details'), 'under the form');
    }

    public function testTheSendingBlockHasTheSubmitLabelAndWhatFollowsASubmission(): void
    {
        $sending = $this->sections($this->render($this->definition(submit: 'Go now')))[0];

        self::assertSame(['Send button' => 'Go now', 'After sending' => 'Thank you!'], $sending['items']);
        self::assertSame('Send', $this->sections($this->render($this->definition()))[0]['items']['Send button'], 'the default label of the button when the editor gave none');
    }

    public function testTheNotificationsBlockHasWhoIsMailedTheCopyTheSubjectAndTheReplyToQuestion(): void
    {
        $notifications = $this->sections($this->render($this->definition()))[1];

        self::assertSame([
            'Mail to' => 'staff@example.org',
            'Copy to the visitor' => 'Yes',
            'Subject of the mail' => 'New message',
            'Reply to the address in' => 'E-mail',
        ], $notifications['items'], 'the question that the mail answers to is named by its label');
    }

    public function testTheNotificationsBlockSaysNobodyAndNoCopyAndLeavesOutWhatIsNotSet(): void
    {
        $notifications = $this->sections($this->render($this->definition(notifications: new Notifications())))[1];

        self::assertSame(['Mail to' => 'Nobody (no mail is sent).', 'Copy to the visitor' => 'No'], $notifications['items']);
    }

    public function testTheSubmissionsBlockLinksToTheTabWhenTheyAreKept(): void
    {
        $html = $this->render($this->definition());
        $submissions = $this->sections($html)[2];

        self::assertSame(['Storage' => 'Kept, and listed in the tab "Submissions". See the submissions'], $submissions['items']);
        self::assertStringContainsString('href="/ibexa.content.view/42/7#the-fragment"', $html, 'a link to the tab of the submissions');
    }

    public function testAFormThatIsOnlyMailedSaysItsSubmissionsAreNotKeptAndHasNoLinkToThem(): void
    {
        $html = $this->render($this->definition(store: false));

        self::assertSame(['Storage' => 'Not kept: they are only mailed.'], $this->sections($html)[2]['items']);
        self::assertStringNotContainsString('the-fragment', $html);
    }

    public function testThePageOfTheConfirmationIsALinkToIt(): void
    {
        $target = (object) ['contentId' => 99, 'id' => 100, 'contentInfo' => (object) ['name' => 'Thanks <page>']];

        $html = $this->render($this->definition(new Confirmation(Confirmation::LOCATION, '', 100)), $target);

        self::assertStringContainsString('The visitor is sent to the page <a href="/ibexa.content.view/99/100">Thanks &lt;page&gt;</a>.', $html);
    }

    public function testAPageTheEditorCannotReadIsNamedByItsId(): void
    {
        $sending = $this->sections($this->render($this->definition(new Confirmation(Confirmation::LOCATION, '', 100))))[0];

        self::assertStringContainsString('the page 100', $sending['items']['After sending']);
    }

    public function testNothingIsLeftAsATranslationKey(): void
    {
        self::assertDoesNotMatchRegularExpression('/\bpreview\.[a-z_]+\b/', strip_tags($this->render($this->definition())));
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
        self::assertLessThan(strrpos($html, '</div>'), strrpos($html, 'ibexa-details'), 'the details are inside it');
        // the block is closed once, at the very end: the configuration is inside it
        self::assertSame(substr_count($html, '<div'), substr_count($html, '</div>'), 'the divs are balanced');
        self::assertSame('</div>', substr(rtrim($html), -6));
    }
}
