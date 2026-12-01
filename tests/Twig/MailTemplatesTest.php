<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Twig;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\DesignEngine\Templating\ThemeTemplateNameResolver;
use Masilia\IbexaFormBuilder\Notification\SubmissionNotificationMessage;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The mails of the forms, rendered for real: the layout, the answers, the two mails, with the texts of the package, and the folders of
 * the designs as Ibexa chains them (the folder of the design of the site first, the package after).
 */
final class MailTemplatesTest extends TestCase
{
    private const PACKAGE = __DIR__.'/../../src/bundle/Resources/views';
    private const TRANSLATIONS = __DIR__.'/../../src/bundle/Resources/translations/';
    private const SUBMISSION = 'emails/masilia_form_submission.html.twig';
    private const COPY = 'emails/masilia_form_copy.html.twig';
    private const PHYSICAL = '@MasiliaIbexaFormBuilder/themes/standard/emails/';

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/masilia_form_mails_'.bin2hex(random_bytes(4));
        mkdir($this->root, 0o777, true);
    }

    protected function tearDown(): void
    {
        $this->remove($this->root);
    }

    private function remove(string $path): void
    {
        foreach (glob($path.'/*') ?: [] as $entry) {
            is_dir($entry) ? $this->remove($entry) : unlink($entry);
        }
        @rmdir($path);
    }

    /** A file in the folder of a design of the test: `$design/emails/$name`. */
    private function inDesign(string $design, string $name, string $source): void
    {
        $directory = $this->root.'/'.$design.'/emails';
        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }
        file_put_contents($directory.'/'.$name, $source);
    }

    /** @param list<string> $designs the designs that have a folder of their own, each one first in its own chain */
    private function twig(array $designs = []): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(self::PACKAGE, 'MasiliaIbexaFormBuilder');
        // the chain of a design: its folder, then the package (the design `standard` of the package)
        foreach (['standard', ...$designs] as $design) {
            if (is_dir($this->root.'/'.$design)) {
                $loader->addPath($this->root.'/'.$design, $design);
            }
            $loader->addPath(self::PACKAGE.'/themes/standard', $design);
        }

        $twig = new Environment($loader, ['autoescape' => 'html', 'strict_variables' => true]);
        $translator = new Translator('en');
        $translator->addLoader('xlf', new XliffFileLoader());
        foreach (['masilia_ibexa_form_builder', 'masilia_ibexa_form_builder_front'] as $domain) {
            $translator->addResource('xlf', self::TRANSLATIONS.$domain.'.en.xlf', 'en', $domain);
        }
        $twig->addExtension(new TranslationExtension($translator));

        return $twig;
    }

    /** @param list<array{fieldId: string, kind: string, label: string, value: mixed}>|null $answers */
    private function message(?array $answers = null, string $language = 'eng-GB', ?int $submission = 42): SubmissionNotificationMessage
    {
        return new SubmissionNotificationMessage(
            7,
            1180,
            $language,
            $submission,
            $answers ?? $this->answers(),
            ['staff@example.org'],
            'New message',
            'ada@example.org',
            true,
            null,
            5_000_000,
            false,
            true,
        );
    }

    /** @return list<array{fieldId: string, kind: string, label: string, value: mixed}> */
    private function answers(): array
    {
        return [
            ['fieldId' => 'f_name', 'kind' => 'text', 'label' => 'Name', 'value' => 'Ada <b>Lovelace</b>'],
            ['fieldId' => 'f_msg', 'kind' => 'textarea', 'label' => 'Message', 'value' => "line one\n<script>alert(1)</script>"],
            ['fieldId' => 'f_agree', 'kind' => 'checkbox', 'label' => 'Agreed', 'value' => true],
            ['fieldId' => 'f_news', 'kind' => 'checkbox', 'label' => 'News', 'value' => false],
            ['fieldId' => 'f_topics', 'kind' => 'checkboxes', 'label' => 'Topics', 'value' => ['climate', 'energy']],
            ['fieldId' => 'f_phone', 'kind' => 'tel', 'label' => 'Phone', 'value' => null],
            ['fieldId' => 'f_cv', 'kind' => 'file', 'label' => 'CV', 'value' => ['name' => 'cv <1>.pdf', 'size' => 2048, 'type' => 'application/pdf', 'path' => '7/a.pdf']],
        ];
    }

    /** @param array<string, mixed> $extra */
    private function render(Environment $twig, string $template, string $design = 'standard', array $extra = []): string
    {
        $message = $extra['message'] ?? $this->message();
        unset($extra['message']);

        return $twig->render('@'.$design.'/'.$template, $extra + ['message' => $message, 'answers' => $message->answers, 'subject' => 'New message', 'design' => $design]);
    }

    private function text(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));
    }

    // ---- the mails

    public function testTheMailToTheTeamHasItsSubjectEveryAnswerWithItsSizeAndItsReference(): void
    {
        $html = $this->render($this->twig(), self::SUBMISSION);

        self::assertStringContainsString('<h1', $html);
        self::assertStringContainsString('Ada &lt;b&gt;Lovelace&lt;/b&gt;', $html, 'what a visitor wrote is escaped');
        self::assertStringContainsString('line one<br />', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
        $text = $this->text($html);
        self::assertStringContainsString('Agreed Yes', $text);
        self::assertStringContainsString('News No', $text);
        self::assertStringContainsString('Topics climate, energy', $text);
        self::assertStringContainsString('Phone —', $text);
        self::assertStringContainsString('CV cv <1>.pdf (2 KB)', $text, 'the name of a file and its size');
        self::assertStringContainsString('Submission 42', $text, 'the reference of the submission');
    }

    public function testTheCopyToTheVisitorHasItsIntroAndTheAnswersWithoutSizesTitleOrReference(): void
    {
        $html = $this->render($this->twig(), self::COPY);
        $text = $this->text($html);

        self::assertStringNotContainsString('<h1', $html);
        self::assertStringContainsString('Ada', $text);
        self::assertStringContainsString('CV cv <1>.pdf', $text);
        self::assertStringNotContainsString('KB', $text, 'the visitor is not told the size of their own file');
        self::assertStringNotContainsString('Submission 42', $text);
        self::assertDoesNotMatchRegularExpression('/\bmail\.[a-z.]+\b/', $text, 'no translation key is left as it is');
    }

    public function testNoTranslationKeyIsLeftInTheMailToTheTeam(): void
    {
        self::assertDoesNotMatchRegularExpression('/\bmail\.[a-z.]+\b/', $this->text($this->render($this->twig(), self::SUBMISSION)));
    }

    public function testTheSubmissionWithoutAReferenceHasNone(): void
    {
        $html = $this->render($this->twig(), self::SUBMISSION, extra: ['message' => $this->message(submission: null)]);

        self::assertStringNotContainsString('Submission', $this->text($html));
    }

    // ---- the layout

    public function testTheDefaultLayoutHasTheSkeletonAndNoBandWithoutABrand(): void
    {
        $html = $this->render($this->twig(), self::SUBMISSION);

        self::assertStringStartsWith('<!doctype html>', ltrim($html));
        self::assertStringContainsString('<html lang="en" dir="ltr">', $html);
        self::assertStringContainsString('border-top:4px solid #1f4e79', $html, 'the colour of the layout, by default');
        self::assertSame(1, substr_count($html, '<table role="presentation" width="600"'));
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('<title>New message</title>', $html);
    }

    public function testAFormInArabicIsWrittenFromRightToLeft(): void
    {
        $html = $this->render($this->twig(), self::SUBMISSION, extra: ['message' => $this->message(language: 'ara-MA')]);

        self::assertStringContainsString('<html lang="ar" dir="rtl">', $html);
    }

    // ---- what a design does

    public function testADesignThatRestylesExtendsTheLayoutOfThePackageAndSaysItsBrand(): void
    {
        $this->inDesign('mattcch', 'masilia_form_layout.html.twig', <<<'TWIG'
            {% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_layout.html.twig' %}
            {% set brand = {name: 'MATTCCh', primary: '#065f46', font: 'Georgia, serif'} %}
            TWIG);

        $twig = $this->twig(['mattcch']);
        foreach ([self::SUBMISSION, self::COPY] as $template) {
            $html = $this->render($twig, $template, 'mattcch');

            self::assertStringContainsString('border-top:4px solid #065f46', $html, $template);
            self::assertStringContainsString('font-family:Georgia, serif', $html);
            self::assertStringContainsString('<span style="font-size:18px;font-weight:600;">MATTCCh</span>', $html, 'a name gives the band');
            self::assertStringContainsString('Ada', $html, 'the content is the one of the package');
            self::assertStringNotContainsString('#1f4e79', $html, 'the default colour is replaced');
        }
    }

    public function testAnImageInTheBrandReplacesTheName(): void
    {
        $this->inDesign('mattcch', 'masilia_form_layout.html.twig', <<<'TWIG'
            {% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_layout.html.twig' %}
            {% set brand = {name: 'MATTCCh', logo: 'https://example.org/logo.png'} %}
            TWIG);

        $html = $this->render($this->twig(['mattcch']), self::SUBMISSION, 'mattcch');

        self::assertStringContainsString('<img src="https://example.org/logo.png" alt="MATTCCh"', $html);
    }

    public function testADesignThatRemakesTheSkeletonReplacesTheLayoutByItsNameForBothMails(): void
    {
        // the frame of a site (as the Hub has): a layout that only has a block `content`, and does not know `brand`
        $this->inDesign('hub', 'masilia_form_layout.html.twig', '<main class="hub-frame">{% block content %}{% endblock %}</main>');

        $twig = $this->twig(['hub']);
        foreach ([self::SUBMISSION, self::COPY] as $template) {
            $html = $this->render($twig, $template, 'hub');

            self::assertStringStartsWith('<main class="hub-frame">', ltrim($html), $template);
            self::assertStringContainsString('Ada', $html);
            self::assertStringNotContainsString('<!doctype', $html, 'the skeleton of the package is not there');
        }
    }

    public function testADesignThatSpecialisesAMailExtendsItByItsPhysicalNameAndGivesABlock(): void
    {
        $this->inDesign('mattcch', 'masilia_form_submission.html.twig', <<<'TWIG'
            {% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_submission.html.twig' %}
            {% block heading %}<h1>A new message for the Alliance</h1>{% endblock %}
            TWIG);

        $html = $this->render($this->twig(['mattcch']), self::SUBMISSION, 'mattcch');

        self::assertStringContainsString('<h1>A new message for the Alliance</h1>', $html);
        self::assertStringContainsString('Ada', $html, 'the answers are those of the package');
        self::assertStringContainsString('Submission 42', $this->text($html), 'and so is the reference');
    }

    public function testADesignThatChangesTheTableOfTheAnswersWritesItByItsName(): void
    {
        $this->inDesign('mattcch', 'masilia_form_answers.html.twig', '<ol>{% for answer in answers %}<li>{{ answer.label }}</li>{% endfor %}</ol>');

        $twig = $this->twig(['mattcch']);

        self::assertStringContainsString('<ol><li>Name</li>', $this->render($twig, self::SUBMISSION, 'mattcch'));
        self::assertStringContainsString('<ol><li>Name</li>', $this->render($twig, self::COPY, 'mattcch'));
        self::assertStringNotContainsString('<ol>', $this->render($twig, self::SUBMISSION, 'standard'), 'the other designs keep the table of the package');
    }

    public function testTwoDesignsInTheSameProcessEachHaveTheirOwnLayout(): void
    {
        $this->inDesign('mattcch', 'masilia_form_layout.html.twig', "{% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_layout.html.twig' %}{% set brand = {primary: '#065f46'} %}");
        $this->inDesign('fossil', 'masilia_form_layout.html.twig', "{% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_layout.html.twig' %}{% set brand = {primary: '#c1272d'} %}");
        $twig = $this->twig(['mattcch', 'fossil']);

        // as a worker does: the messages of the sites, one after another, in the same Twig
        $order = ['mattcch', 'fossil', 'standard', 'mattcch'];
        $colours = ['mattcch' => '#065f46', 'fossil' => '#c1272d', 'standard' => '#1f4e79'];
        foreach ($order as $design) {
            $html = $this->render($twig, self::SUBMISSION, $design);

            self::assertStringContainsString('border-top:4px solid '.$colours[$design], $html, $design);
        }
    }

    public function testTheMutedAndBorderColoursOfTheBrandAreThoseOfTheAnswersAndTheReference(): void
    {
        $this->inDesign('mattcch', 'masilia_form_layout.html.twig', "{% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_layout.html.twig' %}{% set brand = {muted: '#123456', border: '#abcdef'} %}");

        $html = $this->render($this->twig(['mattcch']), self::SUBMISSION, 'mattcch');

        self::assertStringContainsString('color:#123456', $html, 'the labels and the reference');
        self::assertStringContainsString('border-bottom:1px solid #abcdef', $html, 'the rule between the answers');
        self::assertStringNotContainsString('#6b7280', $html);
    }

    public function testWithoutABrandTheColoursOfTheAnswersAreTheDefaults(): void
    {
        $this->inDesign('hub', 'masilia_form_layout.html.twig', '<main>{% block content %}{% endblock %}</main>');

        $html = $this->render($this->twig(['hub']), self::SUBMISSION, 'hub');

        self::assertStringContainsString('color:#6b7280', $html);
        self::assertStringContainsString('border-bottom:1px solid #e3e6ea', $html);
    }

    public function testADesignThatAddsToTheBandGivesTheBlockAndKeepsTheRest(): void
    {
        $this->inDesign('mattcch', 'masilia_form_layout.html.twig', <<<'TWIG'
            {% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_layout.html.twig' %}
            {% set brand = {name: 'MATTCCh'} %}
            {% block brand_header %}{{ parent() }}<tr><td data-rule="gold"></td></tr>{% endblock %}
            TWIG);

        $html = $this->render($this->twig(['mattcch']), self::SUBMISSION, 'mattcch');

        self::assertStringContainsString('MATTCCh</span>', $html, 'the band of the layout');
        self::assertLessThan(strpos($html, 'Ada'), strpos($html, 'data-rule="gold"'), 'the rule is above the content');
    }

    // ---- why the handler names the design

    /** @return array{ConfigResolverInterface, stdClass} a config resolver whose design can be changed, as a siteaccess is in a worker */
    private function siteaccess(): array
    {
        $state = new stdClass();
        $state->design = 'mattcch';
        $config = $this->createMock(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturnCallback(static fn (string $name): mixed => $name === 'design' ? $state->design : null);

        return [$config, $state];
    }

    public function testTheDesignEngineOfIbexaRemembersWhatAtIbexadesignStandsForSoTheHandlerNamesTheDesign(): void
    {
        [$config, $state] = $this->siteaccess();
        $resolver = new ThemeTemplateNameResolver($config);

        self::assertSame('@mattcch/emails/x.twig', $resolver->resolveTemplateName('@ibexadesign/emails/x.twig'));
        $state->design = 'fossil_exit'; // the next message of the worker is of another site
        self::assertSame(
            '@mattcch/emails/x.twig',
            $resolver->resolveTemplateName('@ibexadesign/emails/x.twig'),
            'the name is remembered: the mail of the second site would have the design of the first',
        );
        self::assertSame('@fossil_exit/emails/x.twig', $resolver->resolveTemplateName('@fossil_exit/emails/x.twig'), 'a name of a design is its own: nothing to remember');
    }
}
