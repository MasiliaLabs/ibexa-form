<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Front;

use PHPUnit\Framework\TestCase;

/** The stylesheet of the front office is plain CSS: nothing compiles it, so what it says is checked against what it is written for. */
final class StylesheetTest extends TestCase
{
    private const string ROOT = __DIR__.'/../../src/bundle/Resources/';

    /** The name as a whole: `.masilia-form__choice` is not found in `.masilia-form__choices`. */
    private static function whole(string $name): string
    {
        return '/(?<![\\w-])'.preg_quote($name, '/').'(?![\\w-])/';
    }

    private function css(): string
    {
        return (string) file_get_contents(self::ROOT.'public/front/masilia-form.css');
    }

    /** @return list<string> */
    private function written(): array
    {
        $sources = [self::ROOT.'public/front/masilia-form.js'];
        foreach (glob(self::ROOT.'views/themes/standard/masilia_form/*.twig') ?: [] as $template) {
            $sources[] = $template;
        }

        return array_map(static fn (string $file): string => (string) file_get_contents($file), $sources);
    }

    public function testEveryCustomPropertyTheRulesReadIsGivenADefault(): void
    {
        $css = $this->css();
        preg_match_all('/var\((--masilia-form-[a-z-]+)/', $css, $used);
        preg_match_all('/^\s*(--masilia-form-[a-z-]+):/m', $css, $given);

        self::assertNotEmpty($used[1]);
        self::assertSame([], array_values(array_diff($used[1], $given[1])), 'a token that is read and has no default is undefined in a theme that does not set it');
    }

    public function testTheDefaultsAreInAWhereSoThatAThemeAlwaysWinsWhateverIsLoadedFirst(): void
    {
        self::assertMatchesRegularExpression('/:where\(\.masilia-form-wrapper\)\s*\{[^}]*--masilia-form-accent:/s', $this->css());
    }

    public function testEveryClassTheSheetStylesIsWrittenByATemplateOrTheScript(): void
    {
        preg_match_all('/\.(masilia-form[a-z_-]*)/', $this->css(), $styled);
        $classes = array_unique($styled[1]);
        $sources = implode("\n", $this->written());

        self::assertNotEmpty($classes);
        foreach ($classes as $class) {
            self::assertMatchesRegularExpression(self::whole($class), $sources, sprintf('the sheet styles .%s and nothing writes it', $class));
        }
    }

    public function testEveryClassOfTheMarkupIsStyledOrIsMeantToBeLeftAlone(): void
    {
        $sources = implode("\n", $this->written());
        preg_match_all('/masilia-form(?:__[a-z-]+)+/', $sources, $found);
        $written = array_unique($found[0]);
        // the honeypot is hidden by an inline style: the sheet has nothing to say about it
        $leftAlone = ['masilia-form__hp'];

        $css = $this->css();
        foreach (array_diff($written, $leftAlone) as $class) {
            self::assertMatchesRegularExpression(self::whole('.'.$class), $css, sprintf('%s is in the markup and the sheet does not style it', $class));
        }
    }

    public function testTheRulesUseLogicalPropertiesSoThatARightToLeftSiteNeedsNoOtherSheet(): void
    {
        self::assertDoesNotMatchRegularExpression('/\b(margin|padding)-(left|right)\s*:|\b(left|right)\s*:\s*[0-9-]|text-align\s*:\s*(left|right)/', $this->css());
    }

    public function testWhatTheScriptHidesStaysHidden(): void
    {
        self::assertMatchesRegularExpression('/\.masilia-form-wrapper \[hidden\]\s*\{\s*display:\s*none\s*!important/', $this->css());
    }

    public function testTheReadmeListsEveryTokenTheSheetDefines(): void
    {
        preg_match_all('/^\s*(--masilia-form-[a-z-]+):/m', $this->css(), $given);
        $readme = (string) file_get_contents(__DIR__.'/../../README.md');

        foreach (array_unique($given[1]) as $token) {
            self::assertStringContainsString('`'.$token.'`', $readme, sprintf('%s is defined by the sheet and not in the README', $token));
        }
    }

    /** The part of the sheet that dresses the anti-spam question, from its comment to the end of the file. */
    private function challenge(): string
    {
        $css = $this->css();
        $at = strpos($css, 'The anti-spam question');
        self::assertNotFalse($at, 'the sheet has a block for the anti-spam question');

        return substr($css, $at);
    }

    public function testTheWidgetOfTheAntispamQuestionIsDressedUnderTheQuestionOnly(): void
    {
        $css = $this->css();
        preg_match_all('/^\s*(--altcha-[a-z-]+):/m', $css, $given);

        self::assertNotEmpty($given[1], 'the box gives values to the properties the widget reads');
        // a block that gives them to anything else (the page, a list of selectors, a comment before the selector) would dress the widgets of other packages too
        $withoutComments = (string) preg_replace('~/\*.*?\*/~s', '', $css);
        preg_match_all('/([^{}]+)\{([^{}]*--altcha-[a-z-]+\s*:[^{}]*)\}/', $withoutComments, $blocks);
        self::assertNotEmpty($blocks[1]);
        foreach ($blocks[1] as $selector) {
            foreach (explode(',', $selector) as $one) {
                self::assertStringStartsWith('.masilia-form__challenge', trim($one), 'a block that gives --altcha-* properties is under the question only');
            }
        }
        self::assertMatchesRegularExpression('/^\.masilia-form__challenge\s*\{[^}]*--altcha-color-primary:/ms', $this->challenge());
    }

    public function testTheBoxTakesItsColoursFromTheTokensOfTheForm(): void
    {
        $block = $this->challenge();

        foreach ([
            '--altcha-color-primary' => '--masilia-form-accent',
            '--altcha-color-success' => '--masilia-form-accent',
            '--altcha-color-success-content' => '--masilia-form-accent-contrast',
            '--altcha-color-error' => '--masilia-form-error',
            '--altcha-color-base' => '--masilia-form-surface',
            '--altcha-color-base-content' => '--masilia-form-text',
            '--altcha-border-color' => '--masilia-form-border',
        ] as $widget => $token) {
            self::assertMatchesRegularExpression('/'.preg_quote($widget, '/').':\s*var\('.preg_quote($token, '/').'\)/', $block, sprintf('%s follows %s', $widget, $token));
        }
    }

    public function testTheBoxIsLightWhateverTheSystemIs(): void
    {
        self::assertMatchesRegularExpression('/\.masilia-form__challenge\s*\{[^}]*color-scheme:\s*light;/s', $this->challenge());
    }

    public function testTheBoxHasItsStatesAndRespectsTheSettingsOfTheVisitor(): void
    {
        $block = $this->challenge();

        self::assertStringContainsString("[data-state='error']", $block);
        self::assertStringContainsString("[data-state='expired']", $block);
        self::assertStringContainsString(':focus-visible', $block, 'a ring that shows for the keyboard');
        self::assertMatchesRegularExpression('/@media \(prefers-reduced-motion: reduce\)\s*\{[^@]*\.altcha-spinner/s', $block);
        self::assertMatchesRegularExpression('/@media \(forced-colors: active\)\s*\{[^@]*CanvasText/s', $block);
    }

    public function testTheBoxHasNoPhysicalPropertyForTheRightToLeftSitesNeedNoOtherSheet(): void
    {
        // the tick of the widget has its own rules; here the box is laid out with logical properties only
        self::assertDoesNotMatchRegularExpression('/(?<![\w-])(?:left|right|margin-left|margin-right|padding-left|padding-right|border-left[\w-]*|border-right[\w-]*|border-(?:top|bottom)-(?:left|right)-radius)\s*:|(?:text-align|float|clear)\s*:\s*(?:left|right)\b/', $this->challenge());
    }

    public function testTheBoxOfTheWidgetKeepsItsSizeAndItsTickIsCentredInIt(): void
    {
        $block = $this->challenge();

        // the boxes of the form are 1.125rem; the box of the widget is 22px wide and its tick is laid out for that
        self::assertMatchesRegularExpression('/\.masilia-form__challenge \.altcha-checkbox input\s*\{[^}]*inline-size:\s*var\(--altcha-checkbox-size\)[^}]*block-size:\s*var\(--altcha-checkbox-size\)/s', $block);
        // a tick that is placed by an offset from a corner is off centre as soon as the box is not the size the offset was made for
        self::assertMatchesRegularExpression('/\.masilia-form__challenge \.altcha-checkbox svg\s*\{[^}]*inset:\s*0;[^}]*margin:\s*auto;/s', $block);
    }
}
