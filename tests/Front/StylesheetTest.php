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
}
