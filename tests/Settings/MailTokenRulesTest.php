<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Settings;

use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Masilia\IbexaFormBuilder\Settings\MailTokenRules;
use PHPUnit\Framework\TestCase;

final class MailTokenRulesTest extends TestCase
{
    public function testTheRulesAreTheKeysOfTheTokensOfTheSettings(): void
    {
        self::assertSame(array_keys(FormBuilderSettings::MAIL_TOKENS), MailTokenRules::keys());
    }

    public function testTheDefaultsPassTheRules(): void
    {
        foreach (FormBuilderSettings::MAIL_TOKENS as $key => $default) {
            self::assertTrue(MailTokenRules::valid($key, $default), $key);
        }
    }

    public function testAnUnknownKeyIsRefused(): void
    {
        self::assertStringContainsString('"colour"', (string) MailTokenRules::problem('colour', '#fff'));
    }

    public function testAValueThatIsNotATextIsRefused(): void
    {
        self::assertNotNull(MailTokenRules::problem('primary', 12));
        self::assertNotNull(MailTokenRules::problem('font', ['Inter']));
    }

    public function testWhatCouldCloseARuleOrAnAttributeIsRefused(): void
    {
        foreach ([
            ['primary', '#fff;background:red'], ['primary', "#fff\n"], ['font', 'Arial; x:y'], ['font', "Inter, 'Arial"],
            ['hero', 'https://x.org/a.png}div{color:red'], ['hero', 'https://x.org/a.png)'], ['logo', 'https://x.org/"onerror="x'],
            ['radius', '8'], ['name', str_repeat('a', 101)],
        ] as [$key, $value]) {
            self::assertNotNull(MailTokenRules::problem($key, $value), $key.' '.$value);
        }
    }

    public function testWhatIsWrittenInAMailIsAccepted(): void
    {
        foreach ([
            ['primary', '#065f46'], ['accent', ''], ['logo', ''], ['hero', 'https://example.org/bundles/a/hero-rings.png'], ['font', "'Source Sans 3', Arial, sans-serif"],
            ['heading_font', 'Georgia, serif'], ['radius', '0.5rem'], ['name', 'Acme Initiative'],
        ] as [$key, $value]) {
            self::assertTrue(MailTokenRules::valid($key, $value), $key.' '.$value);
        }
        self::assertNotNull(MailTokenRules::problem('primary', ''), 'a band with no colour is not a band');
    }
}
