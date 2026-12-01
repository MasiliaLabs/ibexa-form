<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Twig;

use PHPUnit\Framework\TestCase;

/** The texts of the admin pages of the package: every key a template asks for is in both languages, and no text is left that none asks for. */
final class AdminTranslationsTest extends TestCase
{
    private const VIEWS = __DIR__.'/../../src/bundle/Resources/views/themes/admin/masilia_form/';
    private const TRANSLATIONS = __DIR__.'/../../src/bundle/Resources/translations/';

    /** @return list<string> the keys of the domain of the package that the templates of the admin ask for */
    private function used(): array
    {
        $keys = [];
        foreach (glob(self::VIEWS.'*.twig') ?: [] as $template) {
            preg_match_all("/'([a-z_]+(?:\\.[a-z_]+)+)'\\|trans(?!\\(\\{\\}, '(?!masilia_ibexa_form_builder'))/", (string) file_get_contents($template), $found);
            $keys = [...$keys, ...$found[1]];
        }

        return array_values(array_unique($keys));
    }

    /** @return list<string> */
    private function declared(string $language): array
    {
        preg_match_all('/<trans-unit id="([^"]+)"/', (string) file_get_contents(self::TRANSLATIONS.'masilia_ibexa_form_builder.'.$language.'.xlf'), $found);

        return $found[1];
    }

    public function testEveryKeyTheTemplatesAskForIsInBothLanguages(): void
    {
        $used = $this->used();

        self::assertNotEmpty($used);
        self::assertSame([], array_values(array_diff($used, $this->declared('en'))), 'missing in English');
        self::assertSame([], array_values(array_diff($used, $this->declared('fr'))), 'missing in French');
    }

    public function testBothLanguagesHaveTheSameKeys(): void
    {
        self::assertSame([], array_values(array_diff($this->declared('en'), $this->declared('fr'))));
        self::assertSame([], array_values(array_diff($this->declared('fr'), $this->declared('en'))));
    }

    public function testNoTextOfThePagesOfTheListTheDetailAndTheTabIsLeftUnused(): void
    {
        $asked = $this->used();
        // asked by PHP, not by a template
        $byCode = ['tab.name'];

        $unused = array_filter(
            $this->declared('en'),
            static fn (string $key): bool => in_array(explode('.', $key)[0], ['list', 'view', 'tab'], true) && !in_array($key, $byCode, true),
        );

        self::assertSame([], array_values(array_diff($unused, $asked)), 'a text that nothing asks for');
    }
}
