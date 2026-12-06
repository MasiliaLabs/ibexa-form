<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Bundle;

use Masilia\Bundle\IbexaForm\DependencyInjection\Configuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

final class ConfigurationTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function process(array $config): array
    {
        return (new Processor())->processConfiguration(new Configuration(), [$config]);
    }

    public function testASiteSaysItsSettingsUnderItsScope(): void
    {
        $config = $this->process(['system' => ['default' => [
            'from_address' => 'contact@example.org',
            'uploads' => ['max_size' => 8, 'mime_types' => ['application/pdf']],
            'rate_limit' => ['limit' => 5, 'interval' => '1 minute'],
        ]]]);

        self::assertSame('contact@example.org', $config['system']['default']['from_address']);
        self::assertSame(8, $config['system']['default']['uploads']['max_size']);
        self::assertSame(['application/pdf'], $config['system']['default']['uploads']['mime_types']);
        self::assertSame(5, $config['system']['default']['rate_limit']['limit']);
    }

    public function testASettingNobodySaysIsNotInTheConfiguration(): void
    {
        // no default in the tree: a scope that does not say a setting leaves it to the scope below
        $config = $this->process(['system' => ['site' => ['admin_notification' => true]]]);

        self::assertSame(['admin_notification' => true], $config['system']['site']);
    }

    public function testABoundIsEnforced(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['system' => ['default' => ['limits' => ['max_fields' => 0]]]]);
    }

    public function testAnUnknownSettingIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['system' => ['default' => ['nope' => 1]]]);
    }

    public function testASiteSaysWhatItDoesAgainstSpam(): void
    {
        $config = $this->process(['system' => ['example_group' => ['spam' => [
            'secret' => 's3cret', 'challenge' => ['cost' => 8000, 'expires' => 600, 'min_seconds' => 0], 'max_links' => 1, 'blocked_words' => ['casino', 'credit'],
        ]]]]);

        self::assertSame(['secret' => 's3cret', 'challenge' => ['cost' => 8000, 'expires' => 600, 'min_seconds' => 0], 'max_links' => 1, 'blocked_words' => ['casino', 'credit']], $config['system']['example_group']['spam']);
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testTheBoundsOfTheSpamSettingsAreEnforced(): void
    {
        foreach ([['challenge' => ['cost' => 10]], ['challenge' => ['expires' => 5]], ['challenge' => ['min_seconds' => -1]], ['max_links' => -1]] as $spam) {
            try {
                $this->process(['system' => ['site' => ['spam' => $spam]]]);
                self::fail('A bound was not enforced: '.json_encode($spam));
            } catch (InvalidConfigurationException) {
            }
        }
    }

    public function testASiteSaysHowItsMailsLook(): void
    {
        $config = $this->process(['system' => ['example_group' => ['mail' => ['tokens' => [
            'name' => 'Example Site', 'logo' => 'https://example.org/logo.png', 'hero' => 'https://example.org/bundles/masiliaibexaform/mail/hero-rings.png', 'heading_font' => "'Playfair Display', Georgia, serif", 'primary' => '#065f46', 'accent' => '#d4a', 'font' => "'Source Sans 3', Arial, sans-serif", 'radius' => '0.5rem',
        ]]]]]);

        self::assertSame('#065f46', $config['system']['example_group']['mail']['tokens']['primary']);
        self::assertSame("'Source Sans 3', Arial, sans-serif", $config['system']['example_group']['mail']['tokens']['font']);
        self::assertSame("'Playfair Display', Georgia, serif", $config['system']['example_group']['mail']['tokens']['heading_font']);
        self::assertStringEndsWith('hero-rings.png', $config['system']['example_group']['mail']['tokens']['hero']);
    }

    public function testAnAccentMayBeSaidEmptyToHaveNone(): void
    {
        $config = $this->process(['system' => ['site' => ['mail' => ['tokens' => ['accent' => '']]]]]);

        self::assertSame('', $config['system']['site']['mail']['tokens']['accent']);
    }

    /** @return array<string, array{string, string}> */
    public static function badTokens(): array
    {
        return [
            'a colour that is a word' => ['primary', 'red'],
            'a colour with a style in it' => ['primary', '#fff;background:url(x)'],
            'a colour with no digits' => ['text', '#12'],
            'an empty primary colour' => ['primary', ''],
            'a font with a style in it' => ['font', 'Arial; background:red'],
            'a radius with no unit' => ['radius', '8'],
            'a radius that is not a size' => ['radius', 'big'],
            'a logo that is not an address' => ['logo', 'logo.png'],
            'a logo with a script' => ['logo', 'javascript:alert(1)'],
            'a logo with a quote' => ['logo', 'https://example.org/"onerror="x'],
            'a hero that is not an address' => ['hero', 'rings.png'],
            'a hero with a bracket that would close the url()' => ['hero', 'https://example.org/a.png);background:red'],
            'a hero with a quote' => ['hero', "https://example.org/a'.png"],
            'a hero with a new line at the end' => ['hero', "https://example.org/a.png\n"],
            'a hero with a semicolon' => ['hero', 'https://example.org/a.png;jsessionid=1'],
            'a hero that closes the rule' => ['hero', 'https://example.org/a.png}div{color:red'],
            'a hero with a backslash' => ['hero', 'https://example.org/a.png\\'],
            'a font with a quote that is not closed' => ['font', "Inter, 'Arial"],
            'a heading font with a quote that is not closed' => ['heading_font', 'Georgia, "serif'],
            'a heading font with a style in it' => ['heading_font', 'Georgia; background:red'],
            'a name that is too long' => ['name', str_repeat('a', 101)],
            'a colour with a new line at the end' => ['primary', "#fff\n"],
            'a logo with a new line at the end' => ['logo', "https://example.org/a.png\n"],
        ];
    }

    #[DataProvider('badTokens')]
    public function testAnInvalidTokenIsRefusedWhenTheConfigurationIsRead(string $key, string $value): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/mail\.tokens/');

        $this->process(['system' => ['default' => ['mail' => ['tokens' => [$key => $value]]]]]);
    }

    public function testAnUnknownTokenIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['system' => ['default' => ['mail' => ['tokens' => ['colour' => '#fff']]]]]);
    }
}
