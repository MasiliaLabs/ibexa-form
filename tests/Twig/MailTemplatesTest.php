<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Twig;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\DesignEngine\Templating\ThemeTemplateNameResolver;
use Masilia\IbexaFormBuilder\Notification\SubmissionNotificationMessage;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extra\CssInliner\CssInlinerExtension;
use Twig\Loader\FilesystemLoader;

/**
 * The mail of the forms, rendered for real (the team's and the visitor's copy), with the texts of the package, the tokens of a site and the
 * folders of the designs as Ibexa chains them (the folder of the design of the site first, the package after).
 */
final class MailTemplatesTest extends TestCase
{
    private const PACKAGE = __DIR__.'/../../src/bundle/Resources/views';
    private const TRANSLATIONS = __DIR__.'/../../src/bundle/Resources/translations/';
    private const MAIL = 'emails/masilia_form_mail.html.twig';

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

    /** @param array<string, mixed> $extra */
    private function render(Environment $twig, string $design = 'standard', array $extra = []): string
    {
        $message = $extra['message'] ?? $this->message();
        unset($extra['message']);

        return $twig->render('@'.$design.'/'.self::MAIL, $extra + [
            'message' => $message,
            'answers' => $message->answers,
            'subject' => 'New message',
            'copy' => false,
            'mail' => FormBuilderSettings::MAIL_TOKENS,
        ]);
    }

    /** @param array<string, string> $tokens what a site says; the rest is the default */
    private function tokens(array $tokens): array
    {
        return ['mail' => $tokens + FormBuilderSettings::MAIL_TOKENS];
    }

    private function text(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));
    }

    // ---- the mail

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
        self::assertStringContainsString('Agreed Yes', $text);
        self::assertStringContainsString('News No', $text);
        self::assertStringContainsString('Topics climate, energy', $text);
        self::assertStringContainsString('Phone —', $text);
        self::assertStringContainsString('CV cv <1>.pdf (2 KB)', $text, 'the name of a file and its size');
        self::assertStringContainsString('Submission 42', $text, 'the reference of the submission');
        self::assertDoesNotMatchRegularExpression('/\bmail\.[a-z.]+\b/', $text, 'no translation key is left as it is');
    }

    public function testTheCopyToTheVisitorHasItsIntroAndTheAnswersWithoutSizesTitleOrReference(): void
    {
        $html = $this->render($this->twig(), extra: ['copy' => true]);
        $text = $this->text($html);

        self::assertStringNotContainsString('<h1', $html);
        self::assertStringContainsString('Ada', $text);
        self::assertStringContainsString('CV cv <1>.pdf', $text);
        self::assertStringNotContainsString('KB', $text, 'the visitor is not told the size of their own file');
        self::assertStringNotContainsString('Submission 42', $text);
        self::assertDoesNotMatchRegularExpression('/\bmail\.[a-z.]+\b/', $text);
        self::assertStringContainsString('Agreed Yes', $text, 'yes and no are said in the texts of the front');
    }

    public function testTheSubmissionWithoutAReferenceHasNone(): void
    {
        $html = $this->render($this->twig(), extra: ['message' => $this->message(submission: null)]);

        self::assertStringNotContainsString('Submission', $this->text($html));
    }

    public function testTheStyleIsPutInlineForTheMailClients(): void
    {
        $html = $this->render($this->twig());

        self::assertMatchesRegularExpression('/<div class="answer" style="[^"]*border-left: 4px solid #1f4e79/', $html);
        self::assertStringContainsString('<html lang="en" dir="ltr">', $html);
        self::assertStringStartsWith('<!doctype html>', strtolower(ltrim($html)));
    }

    public function testAFormInArabicIsWrittenFromRightToLeft(): void
    {
        $html = $this->render($this->twig(), extra: ['message' => $this->message(language: 'ara-MA')]);

        self::assertStringContainsString('<html lang="ar" dir="rtl">', $html);
    }

    // ---- the tokens of a site

    public function testWithoutAnyTokenThereIsNoBandAndNoRule(): void
    {
        $html = $this->render($this->twig());

        self::assertStringNotContainsString('class="header"', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('class="accent"', $html);
    }

    public function testTheTokensChangeTheColoursTheFontAndTheRadius(): void
    {
        $html = $this->render($this->twig(), extra: $this->tokens([
            'primary' => '#065f46', 'contrast' => '#fefefe', 'text' => '#111111', 'muted' => '#222222', 'background' => '#f6f7f9', 'surface' => '#fafafa',
            'font' => "'Source Sans 3', Arial, sans-serif", 'radius' => '16px',
        ]));

        self::assertStringContainsString('border-left: 4px solid #065f46', $html);
        self::assertStringContainsString('color: #065f46', $html, 'the labels');
        self::assertStringContainsString('#fefefe', $html);
        self::assertStringContainsString("font-family: 'Source Sans 3', Arial, sans-serif", $html, 'a quote in a font is not escaped');
        self::assertStringContainsString('border-radius: 16px', $html);
        self::assertStringContainsString('color: #222222', $html, 'the reference');
        self::assertStringNotContainsString('#1f4e79', $html, 'the default colour is replaced');
    }

    public function testANameGivesTheBandAndIsEscaped(): void
    {
        $html = $this->render($this->twig(), extra: $this->tokens(['name' => 'MATTCCh <b>']));

        self::assertStringContainsString('class="header"', $html);
        self::assertStringContainsString('MATTCCh &lt;b&gt;', $html);
        self::assertStringNotContainsString('MATTCCh <b>', $html);
    }

    public function testALogoReplacesTheNameAndTheNameStaysItsAlternativeText(): void
    {
        $html = $this->render($this->twig(), extra: $this->tokens(['name' => 'MATTCCh', 'logo' => 'https://example.org/logo.png']));

        self::assertStringContainsString('<img class="logo" src="https://example.org/logo.png" alt="MATTCCh"', $html);
        self::assertStringNotContainsString('class="brand"', $html);
    }

    public function testAnAccentDrawsARuleUnderTheBandAndNothingWithoutIt(): void
    {
        $with = $this->render($this->twig(), extra: $this->tokens(['name' => 'IMAL', 'accent' => '#D5C28D']));
        $without = $this->render($this->twig(), extra: $this->tokens(['name' => 'IMAL']));

        self::assertStringContainsString('class="accent"', $with);
        self::assertStringContainsString('background: #D5C28D', $with);
        self::assertStringNotContainsString('class="accent"', $without);
    }

    // ---- what a design does

    public function testAFileOfTheSameNameInTheFolderOfADesignReplacesTheMailForBothMails(): void
    {
        $this->inDesign('hub', 'masilia_form_mail.html.twig', '<main class="hub-frame">{{ copy ? "COPY" : "TEAM" }} {% for a in answers %}{{ a.label }};{% endfor %} {{ mail.primary }}</main>');

        $twig = $this->twig(['hub']);

        self::assertSame('<main class="hub-frame">TEAM Name;Message;Agreed;News;Topics;Phone;CV; #1f4e79</main>', $this->render($twig, 'hub'));
        self::assertStringContainsString('COPY', $this->render($twig, 'hub', ['copy' => true]));
        self::assertStringNotContainsString('hub-frame', $this->render($twig, 'standard'), 'the other designs keep the mail of the package');
    }

    public function testTwoDesignsInTheSameProcessEachHaveTheirOwnMailAndTheirOwnTokens(): void
    {
        $this->inDesign('fossil', 'masilia_form_mail.html.twig', 'FOSSIL {{ mail.name }}');
        $twig = $this->twig(['fossil']);

        // as a worker does: the messages of the sites, one after another, in the same Twig
        foreach (['fossil', 'standard', 'fossil', 'standard'] as $design) {
            $html = $this->render($twig, $design, $this->tokens(['name' => 'Site '.$design]));

            if ($design === 'fossil') {
                self::assertSame('FOSSIL Site fossil', $html);
            } else {
                self::assertStringContainsString('Site standard', $html);
                self::assertStringNotContainsString('FOSSIL', $html);
            }
        }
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
