<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Support;

use Masilia\IbexaFormBuilder\Settings\MailSettings;
use Masilia\IbexaFormBuilder\Settings\MailSettingsStore;

/** The settings of the mails kept in an array, for the tests that do not need a database. */
final class InMemoryMailSettingsStore implements MailSettingsStore
{
    /** @var array<string, MailSettings> */
    public array $rows = [];

    public function __construct(MailSettings ...$settings)
    {
        foreach ($settings as $one) {
            $this->rows[$one->site] = $one;
        }
    }

    public function find(string $site): ?MailSettings
    {
        return $this->rows[$site] ?? null;
    }

    public function save(MailSettings $settings): void
    {
        $settings->isEmpty() ? $this->delete($settings->site) : $this->rows[$settings->site] = $settings;
    }

    public function delete(string $site): void
    {
        unset($this->rows[$site]);
    }
}
