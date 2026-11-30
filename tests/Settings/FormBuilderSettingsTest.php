<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Settings;

use Masilia\IbexaFormBuilder\FieldKind\FileKind;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Masilia\IbexaFormBuilder\Tests\Support\ArrayConfigResolver;
use PHPUnit\Framework\TestCase;

final class FormBuilderSettingsTest extends TestCase
{
    public function testWhatNobodySaysKeepsItsDefault(): void
    {
        $settings = ArrayConfigResolver::settings();

        self::assertTrue($settings->enabled());
        self::assertSame(FormBuilderSettings::DEFAULT_FORM_THEME, $settings->formTheme());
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

        self::assertSame(FormBuilderSettings::DEFAULT_FORM_THEME, $settings->formTheme());
        self::assertNull($settings->fromAddress());
        self::assertSame(60, $settings->maxFields());
        self::assertSame(1024 * 1024, $settings->uploadMaxSize());
        self::assertSame(FileKind::DEFAULT_MIME_TYPES, $settings->uploadMimeTypes());
        self::assertNull($settings->retentionDays());
        self::assertNull($settings->rateLimit(), 'a limit without an interval limits nothing');
    }
}
