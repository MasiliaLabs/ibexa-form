<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Twig;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\DesignEngine\Templating\TemplatePathRegistry;
use Ibexa\DesignEngine\Templating\ThemeTemplateNameResolver;
use Ibexa\DesignEngine\Templating\Twig\TwigThemeLoader;
use Masilia\IbexaFormBuilder\Notification\SubmissionNotificationMessage;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Masilia\IbexaFormBuilder\Templating\DesignScopedTemplateNameResolver;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extra\CssInliner\CssInlinerExtension;
use Twig\Loader\FilesystemLoader;

/**
 * The two mails of a form (to the people the form names, recap to the visitor) and their layout, rendered for real: with the texts of
 * the package, the tokens of a site and the design engine of Ibexa (the folder of the design of the site first, the package after),
 * through `@ibexadesign` as the handler does, the design of the siteaccess changing between two mails as it does in a worker.
 */
final class MailTemplatesTest extends TestCase
{
    private const PACKAGE = __DIR__.'/../../src/bundle/Resources/views';
    private const TRANSLATIONS = __DIR__.'/../../src/bundle/Resources/translations/';
    private const TEAM = '@ibexadesign/emails/masilia_form_submission.html.twig';
    private const RECAP = '@ibexadesign/emails/masilia_form_recap.html.twig';
    private const LAYOUT = '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_layout.html.twig';

    private string $root;
    private stdClass $siteaccess;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/masilia_form_mails_'.bin2hex(random_bytes(4));
        mkdir($this->root, 0o777, true);
        $this->siteaccess = new stdClass();
        $this->siteaccess->design = 'standard';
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
        $files = new FilesystemLoader();
        $files->addPath(self::PACKAGE, 'MasiliaIbexaFormBuilder');
        // the chain of a design: its folder, then the package (the design `standard` of the package)
        foreach (['standard', ...$designs] as $design) {
            if (is_dir($this->root.'/'.$design)) {
                $files->addPath($this->root.'/'.$design, $design);
            }
            $files->addPath(self::PACKAGE.'/themes/standard', $design);
        }

        $siteaccess = $this->siteaccess;
        $config = $this->createMock(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturnCallback(static fn (string $name): mixed => $name === 'design' ? $siteaccess->design : null);
        $resolver = new DesignScopedTemplateNameResolver(new ThemeTemplateNameResolver($config));

        $twig = new Environment(new TwigThemeLoader($resolver, new TemplatePathRegistry($this->root), $files), ['autoescape' => 'html', 'strict_variables' => true]);
        $translator = new Translator('en');
        $translator->addLoader('xlf', new XliffFileLoader());
        foreach (['masilia_ibexa_form_builder', 'masilia_ibexa_form_builder_front'] as $domain) {
            $translator->addResource('xlf', self::TRANSLATIONS.$domain.'.en.xlf', 'en', $domain);
        }
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addExtension(new CssInlinerExtension());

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

    /**
     * As the handler does: through `@ibexadesign`, with the design that the siteaccess of the message has.
     *
     * @param array<string, mixed> $extra
     */
    private function render(Environment $twig, string $template = self::TEAM, string $design = 'standard', array $extra = []): string
    {
        $this->siteaccess->design = $design;
        $message = $extra['message'] ?? $this->message();
        unset($extra['message']);

        return $twig->render($template, $extra + [
            'message' => $message,
            'answers' => $message->answers,
            'subject' => 'New message',
            'mail' => FormBuilderSettings::MAIL_TOKENS,
        ]);
    }

    /**
     * @param array<string, string> $tokens what a site says; the rest is the default
     *
     * @return array{mail: array<string, string>}
     */
    private function tokens(array $tokens): array
    {
        return ['mail' => $tokens + FormBuilderSettings::MAIL_TOKENS];
    }

    private function text(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) preg_replace('#<(style|title)\b.*?</\1>#s', '', $html)))));
    }

    /** The opening tag of the element with this class. */
    private function tag(string $html, string $class): string
    {
        self::assertSame(1, preg_match('/<div class="'.$class.'"[^>]*>/', $html, $m), 'a div of class '.$class);

        return $m[0];
    }

    // ---- the mail to the people the form names

    public function testTheMailToTheTeamHasItsSubjectEveryAnswerWithItsSizeAndItsReference(): void
    {
        $html = $this->render($this->twig());

        self::assertStringContainsString('<h1', $html);
        self::assertStringContainsString('Ada &lt;b&gt;Lovelace&lt;/b&gt;', $html, 'what a visitor wrote is escaped');
        self::assertMatchesRegularExpression('#line one<br ?/?>#', $html, 'a new line of the answer is kept');
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
        $text = $this->text($html);
        self::assertStringContainsString('New message', $text);
        self::assertMatchesRegularExpression('/Agreed ✓\s?Yes/', $text, 'a tick and yes');
        self::assertStringContainsString('News No', $text);
        self::assertStringContainsString('Topics climateenergy', $text, 'a list is a chip for each value');
        self::assertSame(2, substr_count($html, 'class="chip"'));
        self::assertStringContainsString('Phone —', $text);
        self::assertStringContainsString('CV cv <1>.pdf 2 KB', $text, 'the name of a file and its size, beside its label');
        self::assertStringNotContainsString('class="file"', $html, 'no box in a table');
        self::assertMatchesRegularExpression('#cv &lt;1&gt;\.pdf <span class="muted"[^>]*>2 KB</span>#', $html, 'the size is in grey');
        self::assertStringContainsString('Submission 42', $text, 'the reference of the submission');
        self::assertDoesNotMatchRegularExpression('/\bmail\.[a-z.]+\b/', $text, 'no translation key is left as it is');
    }

    public function testTheSubmissionWithoutAReferenceHasNone(): void
    {
        $html = $this->render($this->twig(), extra: ['message' => $this->message(submission: null)]);

        self::assertStringNotContainsString('Submission', $this->text($html));
    }

    public function testTheTeamFooterNamesTheSiteWhenItHasAName(): void
    {
        $with = $this->render($this->twig(), extra: $this->tokens(['name' => 'Example Site']));
        $without = $this->render($this->twig());

        self::assertStringContainsString('Sent from a form of Example Site', $this->text($with));
        self::assertStringNotContainsString('class="footer"', $without);
    }

    // ---- the recap to the visitor

    public function testTheRecapHasItsIntroAndTheAnswersWithoutSizesTitleOrReference(): void
    {
        $html = $this->render($this->twig(), self::RECAP);
        $text = $this->text($html);

        self::assertStringNotContainsString('<h1', $html);
        self::assertStringContainsString('Here is a copy of what you sent us.', $text);
        self::assertStringContainsString('Ada', $text);
        self::assertStringContainsString('CV cv <1>.pdf', $text);
        self::assertStringNotContainsString('KB', $text, 'the visitor is not told the size of their own file');
        self::assertStringNotContainsString('<td class="file-size"', $html);
        self::assertStringNotContainsString('Submission 42', $text);
        self::assertMatchesRegularExpression('/Agreed ✓\s?Yes/', $text, 'yes and no are said in the texts of the front');
        self::assertDoesNotMatchRegularExpression('/\bmail\.[a-z.]+\b/', $text);
    }

    public function testTheRecapFooterSaysWhyTheVisitorReceivesIt(): void
    {
        $html = $this->render($this->twig(), self::RECAP, extra: $this->tokens(['name' => 'Example Site']));

        self::assertStringContainsString('You receive this mail because you sent a form on Example Site', $this->text($html));
        self::assertStringNotContainsString('Sent from a form of', $this->text($html));
    }

    // ---- the layout

    public function testTheStyleIsPutInlineForTheMailClients(): void
    {
        foreach ([self::TEAM, self::RECAP] as $template) {
            $html = $this->render($this->twig(), $template);

            self::assertMatchesRegularExpression('/<td class="label row-label" style="[^"]*border-bottom: 1px solid #f3f4f6/', $html, $template);
            self::assertMatchesRegularExpression('/<div class="hero" style="[^"]*background-color: #1f4e79/', $html, 'the colour of the band is there before any image');
            self::assertStringStartsWith('<!doctype html>', strtolower(ltrim($html)));
            self::assertStringContainsString('<html lang="en" dir="ltr">', $html);
        }
    }

    public function testTheFontTheColourAndTheBackgroundAreOnAnElementThatSurvivesGmail(): void
    {
        $page = $this->tag($this->render($this->twig(), extra: $this->tokens(['font' => "'Source Sans 3', Arial", 'text' => '#111111', 'background' => '#f6f7f9'])), 'page');

        self::assertStringContainsString("font-family: 'Source Sans 3', Arial", $page, 'Gmail drops the body');
        self::assertStringContainsString('color: #111111', $page);
        self::assertStringContainsString('background: #f6f7f9', $page);
    }

    public function testAFormInArabicIsWrittenFromRightToLeftOnTheHtmlAndTheContainer(): void
    {
        foreach ([self::TEAM, self::RECAP] as $template) {
            $html = $this->render($this->twig(), $template, extra: ['message' => $this->message(language: 'ara-MA')]);

            self::assertStringContainsString('<html lang="ar" dir="rtl">', $html, $template);
            $page = $this->tag($html, 'page');
            self::assertStringContainsString('dir="rtl"', $page, 'Gmail drops the html element');
            self::assertStringContainsString('lang="ar"', $page);
            self::assertMatchesRegularExpression('/<span class="brand" style="[^"]*margin-right: 16px/', $this->render($this->twig(), $template, extra: ['message' => $this->message(language: 'ara-MA')] + $this->tokens(['name' => 'Acme'])), 'the space of the name is on the side where the text starts');
        }
    }

    // ---- the tokens of a site

    public function testWithoutAnyTokenThereIsNoBrandRowNoRuleAndTheBandHasTheTitle(): void
    {
        $html = $this->render($this->twig());

        self::assertStringNotContainsString('class="brandrow"', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('class="rule"', $html);
        self::assertStringContainsString('<h1', $html, 'the band still has the title');
    }

    public function testTheTokensChangeTheColoursTheFontAndTheRadius(): void
    {
        $html = $this->render($this->twig(), extra: $this->tokens([
            'primary' => '#065f46', 'contrast' => '#fefefe', 'text' => '#111111', 'muted' => '#222222', 'background' => '#f6f7f9', 'surface' => '#fafafa',
            'font' => "'Source Sans 3', Arial, sans-serif", 'radius' => '24px',
        ]));

        self::assertStringContainsString('background-color: #065f46', $html, 'the band');
        self::assertStringContainsString('color: #065f46', $html, 'the labels');
        self::assertStringContainsString('#fefefe', $html);
        self::assertStringContainsString("font-family: 'Source Sans 3', Arial, sans-serif", $html, 'a quote in a font is not escaped');
        self::assertStringContainsString('border-radius: 24px', $html);
        self::assertStringContainsString('color: #222222', $html, 'the reference');
        self::assertStringNotContainsString('#1f4e79', $html, 'the default colour is replaced');
    }

    public function testANameGivesTheBrandRowAndIsEscaped(): void
    {
        $html = $this->render($this->twig(), extra: $this->tokens(['name' => 'Example Site <b>']));

        self::assertStringContainsString('class="brandrow"', $html);
        self::assertStringContainsString('Example Site &lt;b&gt;', $html);
        self::assertStringNotContainsString('Example Site <b>', $html);
    }

    public function testALogoReplacesTheNameAndTheNameStaysItsAlternativeText(): void
    {
        $html = $this->render($this->twig(), extra: $this->tokens(['name' => 'Example Site', 'logo' => 'https://example.org/logo.png']));

        self::assertStringContainsString('<img class="logo" src="https://example.org/logo.png" alt="Example Site"', $html);
        self::assertStringNotContainsString('class="mark"', $html);
    }

    public function testTheAccentIsTheRingOfTheLogoAndTheRuleOfTheFooter(): void
    {
        $with = $this->render($this->twig(), extra: $this->tokens(['name' => 'Acme', 'accent' => '#D5C28D']));
        $without = $this->render($this->twig(), extra: $this->tokens(['name' => 'Acme']));

        self::assertMatchesRegularExpression('/<span class="mark" style="[^"]*border: 2px solid #D5C28D/', $with);
        self::assertStringContainsString('class="rule"', $with);
        self::assertMatchesRegularExpression('/<span class="mark" style="[^"]*border: 2px solid #ffffff/', $without, 'without an accent the ring is the colour of the text of the band');
        self::assertStringNotContainsString('class="rule"', $without);
    }

    public function testTheHeroImageIsBehindTheTitleAndTheColourStaysBehindTheImage(): void
    {
        $url = 'https://example.org/bundles/masiliaibexaformbuilder/mail/hero-rings.png';
        $with = $this->render($this->twig(), extra: $this->tokens(['hero' => $url]));
        $without = $this->render($this->twig());

        self::assertMatchesRegularExpression('/<div class="hero" style="[^"]*background-color: #1f4e79;[^"]*background-image: url\(\'https:\/\/example\.org\/bundles[^"]*hero-rings\.png\'\);/', $with, 'the colour first: a client that reads no image keeps it');
        self::assertStringNotContainsString('radial-gradient', $with, 'the image carries its glow: a client that cannot read a gradient next to an image would lose both');
        self::assertStringNotContainsString('url(', $without);
        self::assertStringContainsString('radial-gradient', $without, 'the glow is there without an image');
    }

    public function testADesignThatGivesTheBrandOrTheTitleChangesItForBothMails(): void
    {
        $this->inDesign('example', 'masilia_form_layout.html.twig', <<<'TWIG'
            {% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_layout.html.twig' %}
            {% block brand %}<div data-brand="own">{{ mail.name }} / own</div>{% endblock %}
            TWIG);
        $this->inDesign('other', 'masilia_form_submission.html.twig', <<<'TWIG'
            {% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_submission.html.twig' %}
            {% block title %}<h1>OWN TITLE</h1>{% endblock %}
            TWIG);
        $twig = $this->twig(['example', 'other']);

        foreach ([self::TEAM, self::RECAP] as $template) {
            $html = $this->render($twig, $template, 'example', $this->tokens(['name' => 'Example Site']));

            self::assertStringContainsString('<div data-brand="own">Example Site / own</div>', $html, $template);
            self::assertStringNotContainsString('class="mark"', $html);
        }
        self::assertMatchesRegularExpression('#<h1[^>]*>OWN TITLE</h1>#', $this->render($twig, self::TEAM, 'other'));
        self::assertStringNotContainsString('OWN TITLE', $this->render($twig, self::RECAP, 'other'), 'the recap of the package keeps its own title');
    }

    // ---- the answers, compact

    /**
     * @param list<array{fieldId: string, kind: string, label: string, value: mixed}> $answers
     *
     * @return list<string> the rows of the table of the answers, as HTML
     */
    private function rows(array $answers, string $template = self::TEAM): array
    {
        $html = $this->render($this->twig(), $template, extra: ['message' => $this->message($answers)]);
        self::assertSame(1, preg_match('#<table class="answers".*?</table>#s', $html, $table));
        preg_match_all('#<tr>.*?</tr>#s', $table[0], $rows);

        return $rows[0];
    }

    public function testAShortAnswerIsOneRowWithItsLabelAndItsValueSideBySide(): void
    {
        $rows = $this->rows([['fieldId' => 'f_name', 'kind' => 'text', 'label' => 'Name', 'value' => 'Ada']]);

        self::assertCount(1, $rows);
        self::assertMatchesRegularExpression('#<td class="label row-label[^"]*"[^>]*>Name</td>\s*<td class="value row-value[^"]*"[^>]*>Ada</td>#', $rows[0]);
    }

    public function testALongAnswerKeepsTheWholeWidthUnderItsLabel(): void
    {
        $long = [
            'a textarea, even a short one' => ['textarea', 'Hi'],
            'a text with a new line' => ['text', "one\ntwo"],
            'a text of more than 60 characters' => ['text', str_repeat('word ', 13)],
        ];
        foreach ($long as $why => [$kind, $value]) {
            $rows = $this->rows([['fieldId' => 'f', 'kind' => $kind, 'label' => 'Message', 'value' => $value]]);

            self::assertCount(2, $rows, $why);
            self::assertMatchesRegularExpression('#<td class="label row-wide-label"[^>]*colspan="2"[^>]*>Message</td>#', $rows[0], $why);
            self::assertMatchesRegularExpression('#<td class="value row-wide-value[^"]*"[^>]*colspan="2"[^>]*>#', $rows[1], $why);
        }
        self::assertCount(1, $this->rows([['fieldId' => 'f', 'kind' => 'text', 'label' => 'Topic', 'value' => str_repeat('a', 60)]]), 'sixty characters is still a short answer');
    }

    public function testOnlyTheLastRowHasNoRule(): void
    {
        $rows = $this->rows([
            ['fieldId' => 'a', 'kind' => 'text', 'label' => 'A', 'value' => '1'],
            ['fieldId' => 'b', 'kind' => 'text', 'label' => 'B', 'value' => '2'],
            ['fieldId' => 'c', 'kind' => 'textarea', 'label' => 'C', 'value' => '3'],
        ]);

        self::assertCount(4, $rows);
        self::assertStringNotContainsString(' last"', $rows[0].$rows[1].$rows[2]);
        self::assertStringContainsString('row-wide-value last"', $rows[3]);
        self::assertStringContainsString('border-bottom: 0', $rows[3]);
    }

    public function testTheAnswersAreOneTableForPresentationAndItIsTheOnlyOne(): void
    {
        $html = $this->render($this->twig());

        self::assertSame(1, substr_count($html, '<table'));
        self::assertMatchesRegularExpression('#<table class="answers"[^>]*role="presentation"#', $html);
    }

    public function testTheLayoutIsRestyledForSmallScreensAndStacksTheColumns(): void
    {
        $html = $this->render($this->twig());

        self::assertStringContainsString('@media only screen and (max-width: 480px)', $html);
        self::assertMatchesRegularExpression('/\.row-label, \.row-value \{ display: block !important; width: auto !important;/', $html);
        self::assertStringContainsString('h1 { font-size: 24px !important; }', $html);
    }

    public function testInArabicTheLabelHasItsSpaceOnTheSideWhereTheValueIs(): void
    {
        $html = $this->render($this->twig(), extra: ['message' => $this->message(language: 'ara-MA')]);
        $ltr = $this->render($this->twig());

        self::assertMatchesRegularExpression('/<td class="label row-label[^"]*" style="[^"]*padding-left: 16px/', $html);
        self::assertMatchesRegularExpression('/<td class="label row-label[^"]*" style="[^"]*padding-right: 16px/', $ltr);
    }

    // ---- the preview of the admin: the parts that can be clicked

    /** @return list<string> the names of the data-slot of the html, in order of appearance */
    private function slots(string $html): array
    {
        preg_match_all('/data-slot="([a-z_]+)"/', $html, $found);

        return $found[1];
    }

    public function testTheRealMailsHaveNeitherPartsToClickNorPlaces(): void
    {
        foreach ([self::TEAM, self::RECAP] as $template) {
            foreach ([[], $this->tokens(['name' => 'Example Site', 'accent' => '#D5C28D']) + ['texts' => ['tagline' => 'T', 'copyright' => 'C']]] as $extra) {
                $html = $this->render($this->twig(), $template, extra: $extra);

                self::assertStringNotContainsString('data-slot', $html, $template);
                self::assertStringNotContainsString('placeholder', $html, 'not even in the style');
            }
        }
    }

    public function testThePreviewHasAPartForEachThingThatCanBeEdited(): void
    {
        $html = $this->render($this->twig(), extra: $this->tokens(['name' => 'Example Site']) + ['texts' => ['tagline' => 'Together', 'copyright' => '© 2026'], 'preview' => true]);

        self::assertSame(['page', 'card', 'band', 'brand', 'tagline', 'title', 'content', 'footer', 'copyright'], $this->slots($html));
    }

    public function testInThePreviewWhatIsEmptyIsAPlaceToClick(): void
    {
        $html = $this->render($this->twig(), self::RECAP, extra: ['preview' => true]);
        $text = $this->text($html);

        self::assertSame(['page', 'card', 'band', 'brand', 'tagline', 'title', 'content', 'footer', 'copyright'], $this->slots($html));
        self::assertStringContainsString('Name of the site', $text, 'no name, no logo: a place for them');
        self::assertStringContainsString('Add a tagline', $text);
        self::assertStringContainsString('Add a footer', $text);
        self::assertStringContainsString('Add a copyright', $text);
        self::assertMatchesRegularExpression('/<div class="tagline placeholder"[^>]*data-slot="tagline"/', $html);
        self::assertStringContainsString('.placeholder {', $html, 'the style of the places is in the style of the preview');
    }

    public function testInThePreviewWhatTheSiteWroteIsNotAPlace(): void
    {
        $html = $this->render($this->twig(), extra: $this->tokens(['name' => 'Example Site', 'logo' => 'https://example.org/l.png']) + ['texts' => ['tagline' => 'Together', 'copyright' => '© 2026', 'team_footer' => 'Sent from here'], 'preview' => true]);

        self::assertStringNotContainsString('placeholder', preg_replace('#<style.*?</style>#s', '', $html) ?? '');
        self::assertStringContainsString('Sent from here', $html);
    }

    // ---- the texts of the site

    public function testTheTaglineIsUnderTheNameInTheBand(): void
    {
        $html = $this->render($this->twig(), extra: $this->tokens(['name' => 'Example Site']) + ['texts' => ['tagline' => 'Together <b>for energy</b>']]);

        self::assertMatchesRegularExpression('#class="brand"[^>]*>Example Site</span>.*class="tagline"[^>]*>Together &lt;b&gt;for energy&lt;/b&gt;</div>#s', $html, 'after the name, and escaped');
        self::assertStringNotContainsString('class="tagline"', $this->render($this->twig(), extra: $this->tokens(['name' => 'Example Site'])));
    }

    public function testATaglineAloneHasItsBrandRowEvenWithoutANameOrALogo(): void
    {
        $html = $this->render($this->twig(), extra: ['texts' => ['tagline' => 'Together']]);

        self::assertStringContainsString('class="brandrow"', $html);
        self::assertStringNotContainsString('class="mark"', $html);
    }

    public function testTheCopyrightIsALineOfTheFooterWithOrWithoutAName(): void
    {
        $withName = $this->render($this->twig(), extra: $this->tokens(['name' => 'Example Site']) + ['texts' => ['copyright' => '© 2026 Example Site <i>Rabat</i>']]);
        $alone = $this->render($this->twig(), extra: ['texts' => ['copyright' => '© 2026']]);

        self::assertMatchesRegularExpression('#class="footer"[^>]*>.*Sent from a form of Example Site.*class="copyright"[^>]*>© 2026 Example Site &lt;i&gt;Rabat&lt;/i&gt;</div>#s', $withName);
        self::assertStringContainsString('class="copyright"', $alone, 'the footer exists for the copyright alone');
        self::assertStringNotContainsString('Sent from', $alone);
        self::assertStringNotContainsString('class="copyright"', $this->render($this->twig(), extra: $this->tokens(['name' => 'Example Site'])));
    }

    public function testTheTextsOfTheSiteReplaceTheTranslationsOfThePackage(): void
    {
        $texts = ['team_footer' => 'Sent from the contact page', 'recap_footer' => 'You wrote to us', 'recap_intro' => 'Thank you, here is what we received.'];
        $tokens = $this->tokens(['name' => 'Example Site']);

        $team = $this->text($this->render($this->twig(), extra: $tokens + ['texts' => $texts]));
        $recap = $this->text($this->render($this->twig(), self::RECAP, extra: $tokens + ['texts' => $texts]));

        self::assertStringContainsString('Sent from the contact page', $team);
        self::assertStringNotContainsString('Sent from a form of', $team);
        self::assertStringContainsString('Thank you, here is what we received.', $recap);
        self::assertStringContainsString('You wrote to us', $recap);
        self::assertStringNotContainsString('Here is a copy', $recap);
        self::assertStringNotContainsString('You receive this mail', $recap);
    }

    public function testWhatTheSiteDidNotWriteKeepsTheTranslation(): void
    {
        $recap = $this->text($this->render($this->twig(), self::RECAP, extra: $this->tokens(['name' => 'Example Site']) + ['texts' => ['copyright' => '© 2026']]));

        self::assertStringContainsString('Here is a copy of what you sent us.', $recap);
        self::assertStringContainsString('You receive this mail because you sent a form on Example Site', $recap);
    }

    public function testATextOfTheSiteIsEscapedInTheIntroOfTheRecap(): void
    {
        $html = $this->render($this->twig(), self::RECAP, extra: ['texts' => ['recap_intro' => '<script>alert(1)</script>']]);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testTheTitleIsInTheFontOfTheHeadings(): void
    {
        $tokens = $this->tokens(['heading_font' => "'Playfair Display', Georgia, serif"]);

        self::assertMatchesRegularExpression('/<h1 style="[^"]*font-family: \'Playfair Display\', Georgia, serif/', $this->render($this->twig(), extra: $tokens));
        self::assertMatchesRegularExpression('/<p class="lead" style="[^"]*font-family: \'Playfair Display\', Georgia, serif/', $this->render($this->twig(), self::RECAP, extra: $tokens));
        self::assertMatchesRegularExpression('/<h1 style="[^"]*font-family: Georgia, /', $this->render($this->twig()), 'Georgia by default');
    }

    public function testTheReferenceAndTheTitleAreInTheBandAboveTheAnswers(): void
    {
        $html = $this->render($this->twig());

        self::assertLessThan(strpos($html, 'class="content"'), strpos($html, 'Submission 42'), 'in the band');
        self::assertLessThan(strpos($html, 'class="content"'), strpos($html, '<h1'));
        self::assertStringContainsString('class="pill"', $html);
        self::assertStringNotContainsString('class="pill"', $this->render($this->twig(), extra: ['message' => $this->message(submission: null)]));
    }

    // ---- what a design does

    public function testADesignThatGivesABlockToTheLayoutChangesBothMails(): void
    {
        $this->inDesign('example', 'masilia_form_layout.html.twig', <<<'TWIG'
            {% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_layout.html.twig' %}
            {% block footer %}<div data-footer="alliance">The Alliance</div>{% endblock %}
            {% block header %}{{ parent() }}<div data-rule="gold"></div>{% endblock %}
            TWIG);
        $twig = $this->twig(['example']);

        foreach ([self::TEAM, self::RECAP] as $template) {
            $html = $this->render($twig, $template, 'example', $this->tokens(['name' => 'Example Site']));

            self::assertStringContainsString('<div data-footer="alliance">The Alliance</div>', $html, $template);
            self::assertStringContainsString('class="brand"', $html, 'the band of the layout, kept by parent()');
            self::assertLessThan(strpos($html, 'Ada'), strpos($html, 'data-rule="gold"'), 'the rule is above the content');
            self::assertStringContainsString('Ada', $html, 'the answers are those of the package');
        }
        // the mails still say what only they say
        self::assertStringContainsString('Submission 42', $this->text($this->render($twig, self::TEAM, 'example')));
        self::assertStringContainsString('Here is a copy', $this->text($this->render($twig, self::RECAP, 'example')));
    }

    public function testADesignThatAddsToTheStyleKeepsTheRest(): void
    {
        $this->inDesign('example', 'masilia_form_layout.html.twig', <<<'TWIG'
            {% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_layout.html.twig' %}
            {% block style %}{{ parent() }} h1 { text-transform: uppercase; }{% endblock %}
            TWIG);

        $html = $this->render($this->twig(['example']), self::TEAM, 'example');

        self::assertMatchesRegularExpression('/<h1 style="[^"]*text-transform: uppercase/', $html);
        self::assertStringContainsString('border-bottom: 1px solid #f3f4f6', $html, 'the style of the package is still there');
    }

    public function testADesignThatWritesAMailOfTheSameNameReplacesItAndTheOtherStaysThePackages(): void
    {
        $this->inDesign('hub', 'masilia_form_submission.html.twig', '<main class="hub-frame">TEAM {% for a in answers %}{{ a.label }};{% endfor %} {{ mail.primary }}</main>');
        $twig = $this->twig(['hub']);

        self::assertSame('<main class="hub-frame">TEAM Name;Message;Agreed;News;Topics;Phone;CV; #1f4e79</main>', $this->render($twig, self::TEAM, 'hub'));
        self::assertStringContainsString('Here is a copy', $this->render($twig, self::RECAP, 'hub'), 'the recap of the package');
        self::assertStringNotContainsString('hub-frame', $this->render($twig, self::TEAM, 'standard'), 'the other designs keep the mail of the package');
    }

    public function testTheMessagesOfSeveralSitesInTheSameProcessEachHaveTheirOwnDesign(): void
    {
        $this->inDesign('other', 'masilia_form_layout.html.twig', "{% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_layout.html.twig' %}{% block footer %}<div>OTHER FOOTER</div>{% endblock %}");
        $this->inDesign('example', 'masilia_form_layout.html.twig', "{% extends '@MasiliaIbexaFormBuilder/themes/standard/emails/masilia_form_layout.html.twig' %}{% block footer %}<div>EXAMPLE FOOTER</div>{% endblock %}");
        $twig = $this->twig(['other', 'example']);

        // as a worker does: the messages of the sites, one after another, in the same Twig, always through @ibexadesign
        foreach ([['other', 'OTHER FOOTER'], ['example', 'EXAMPLE FOOTER'], ['standard', ''], ['other', 'OTHER FOOTER'], ['example', 'EXAMPLE FOOTER']] as [$design, $footer]) {
            foreach ([self::TEAM, self::RECAP] as $template) {
                $html = $this->render($twig, $template, $design);

                if ($footer === '') {
                    self::assertStringNotContainsString('FOOTER', $html, $design);
                } else {
                    self::assertStringContainsString($footer, $html, $design.' '.$template);
                    self::assertSame(1, preg_match_all('/FOOTER/', $html), 'only the footer of the design of the message');
                }
            }
        }
    }
}
