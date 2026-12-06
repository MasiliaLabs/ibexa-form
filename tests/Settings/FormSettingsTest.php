<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Settings;

use Masilia\IbexaForm\FieldKind\FileKind;
use Masilia\IbexaForm\Settings\FormSettings;
use Masilia\IbexaForm\Tests\Support\ArrayConfigResolver;
use PHPUnit\Framework\TestCase;

final class FormSettingsTest extends TestCase
{
    public function testWhatNobodySaysKeepsItsDefault(): void
    {
        $settings = ArrayConfigResolver::settings();

        self::assertTrue($settings->enabled());
        self::assertSame(FormSettings::DEFAULT_FORM_THEME, $settings->formTheme());
        self::assertNull($settings->fromAddress());
        self::assertFalse($settings->adminNotification());
        self::assertSame(60, $settings->maxFields());
        self::assertSame(5000, $settings->maxLength());
        self::assertSame(5 * 1024 * 1024, $settings->uploadMaxSize());
        self::assertSame(FileKind::DEFAULT_MIME_TYPES, $settings->uploadMimeTypes());
        self::assertSame(5 * 1024 * 1024, $settings->attachMaxSize());
        self::assertNull($settings->retentionDays());
        self::assertSame(25, $settings->paginationLimit());
        self::assertNull($settings->rateLimit());
    }

    public function testASiteSaysWhatItNeeds(): void
    {
        $settings = ArrayConfigResolver::settings([
            'enabled' => false,
            'form_theme' => '@ibexadesign/hub/form_theme.html.twig',
            'from_address' => 'contact@example.org',
            'admin_notification' => true,
            'limits.max_fields' => 10,
            'limits.max_length' => 200,
            'uploads.max_size' => 2,
            'uploads.mime_types' => ['application/pdf'],
            'mail.attach_max_size' => 0,
            'retention_days' => 90,
            'pagination.limit' => 50,
            'rate_limit.limit' => 3,
            'rate_limit.interval' => '1 minute',
        ]);

        self::assertFalse($settings->enabled());
        self::assertSame('@ibexadesign/hub/form_theme.html.twig', $settings->formTheme());
        self::assertSame('contact@example.org', $settings->fromAddress());
        self::assertTrue($settings->adminNotification());
        self::assertSame(10, $settings->maxFields());
        self::assertSame(200, $settings->maxLength());
        self::assertSame(2 * 1024 * 1024, $settings->uploadMaxSize());
        self::assertSame(['application/pdf'], $settings->uploadMimeTypes());
        self::assertSame(0, $settings->attachMaxSize());
        self::assertSame(90, $settings->retentionDays());
        self::assertSame(50, $settings->paginationLimit());
        self::assertSame(['limit' => 3, 'interval' => '1 minute'], $settings->rateLimit());
    }

    public function testAnUnusableValueFallsBackInsteadOfBreakingTheForm(): void
    {
        $settings = ArrayConfigResolver::settings([
            'form_theme' => '',
            'from_address' => '',
            'limits.max_fields' => 'many',
            'uploads.max_size' => 0,
            'uploads.mime_types' => [],
            'retention_days' => 0,
            'rate_limit.limit' => 5,
        ]);

        self::assertSame(FormSettings::DEFAULT_FORM_THEME, $settings->formTheme());
        self::assertNull($settings->fromAddress());
        self::assertSame(60, $settings->maxFields());
        self::assertSame(1024 * 1024, $settings->uploadMaxSize());
        self::assertSame(FileKind::DEFAULT_MIME_TYPES, $settings->uploadMimeTypes());
        self::assertNull($settings->retentionDays());
        self::assertNull($settings->rateLimit(), 'a limit without an interval limits nothing');
    }

    public function testTheMailsHaveTheirDefaultLookWhenASiteSaysNothing(): void
    {
        self::assertSame(FormSettings::MAIL_TOKENS, ArrayConfigResolver::settings()->mailTokens());
        self::assertSame('', ArrayConfigResolver::settings()->mailTokens()['name']);
        self::assertSame('', ArrayConfigResolver::settings()->mailTokens()['hero'], 'no image unless a site gives one');
        self::assertSame('16px', ArrayConfigResolver::settings()->mailTokens()['radius']);
        self::assertStringStartsWith('Georgia', ArrayConfigResolver::settings()->mailTokens()['heading_font']);
    }

    public function testASiteSaysTheKeysItChangesAndTheRestKeepsItsDefault(): void
    {
        $tokens = ArrayConfigResolver::settings(['mail.tokens.primary' => '#065f46', 'mail.tokens.name' => 'Example Site', 'mail.tokens.accent' => '#d4a843', 'mail.tokens.hero' => 'https://example.org/a.png', 'mail.tokens.heading_font' => 'Playfair Display, serif'])->mailTokens();

        self::assertSame('#065f46', $tokens['primary']);
        self::assertSame('Example Site', $tokens['name']);
        self::assertSame('#d4a843', $tokens['accent']);
        self::assertSame('https://example.org/a.png', $tokens['hero']);
        self::assertSame('Playfair Display, serif', $tokens['heading_font']);
        self::assertSame(FormSettings::MAIL_TOKENS['text'], $tokens['text'], 'what is not said is the default');
        self::assertSame(FormSettings::MAIL_TOKENS['font'], $tokens['font']);
    }

    public function testAnEmptyColourFallsBackButAnEmptyNameLogoOrAccentIsNothing(): void
    {
        $tokens = ArrayConfigResolver::settings(['mail.tokens.primary' => '', 'mail.tokens.name' => '', 'mail.tokens.accent' => ''])->mailTokens();

        self::assertSame(FormSettings::MAIL_TOKENS['primary'], $tokens['primary'], 'a band with no colour is not a band');
        self::assertSame('', $tokens['name']);
        self::assertSame('', $tokens['accent'], 'no rule');
    }

    public function testAValueThatIsNotATextFallsBack(): void
    {
        $tokens = ArrayConfigResolver::settings(['mail.tokens.primary' => 12, 'mail.tokens.font' => ['Inter']])->mailTokens();

        self::assertSame(FormSettings::MAIL_TOKENS['primary'], $tokens['primary']);
        self::assertSame(FormSettings::MAIL_TOKENS['font'], $tokens['font']);
    }

    public function testNothingAgainstSpamIsOnByDefault(): void
    {
        $settings = ArrayConfigResolver::settings();

        self::assertNull($settings->spamSecret());
        self::assertNull($settings->maxLinks());
        self::assertSame([], $settings->blockedWords());
        self::assertSame(5000, $settings->challengeCost());
        self::assertSame(3600, $settings->challengeLifetime());
        self::assertSame(2, $settings->challengeMinSeconds());
    }

    public function testASiteSaysWhatItDoesAgainstSpam(): void
    {
        $settings = ArrayConfigResolver::settings([
            'spam.secret' => 'mine', 'spam.challenge.cost' => 8000, 'spam.challenge.expires' => 600, 'spam.challenge.min_seconds' => 0,
            'spam.max_links' => 0, 'spam.blocked_words' => ['casino', '', 12, 'credit'],
        ]);

        self::assertSame('mine', $settings->spamSecret());
        self::assertSame(8000, $settings->challengeCost());
        self::assertSame(600, $settings->challengeLifetime());
        self::assertSame(0, $settings->challengeMinSeconds());
        self::assertSame(0, $settings->maxLinks(), 'no link at all is a limit');
        self::assertSame(['casino', 'credit'], $settings->blockedWords());
    }

    public function testWhatIsNotUsableFallsBack(): void
    {
        $settings = ArrayConfigResolver::settings(['spam.secret' => '', 'spam.max_links' => 'many', 'spam.blocked_words' => 'casino', 'spam.challenge.min_seconds' => -4]);

        self::assertNull($settings->spamSecret());
        self::assertNull($settings->maxLinks());
        self::assertSame([], $settings->blockedWords());
        self::assertSame(0, $settings->challengeMinSeconds());
    }
}
