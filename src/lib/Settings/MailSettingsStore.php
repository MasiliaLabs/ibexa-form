<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Settings;

/**
 * Where the settings of the mails of the sites are kept: one row for each site of the registry of sites.
 *
 * @internal
 */
interface MailSettingsStore
{
    /** What the site has set; null when it has set nothing (its mails are the config and the defaults) */
    public function find(string $site): ?MailSettings;

    /** Writes everything the site has set, in place of what it had; settings that say nothing delete the row. */
    public function save(MailSettings $settings): void;

    public function delete(string $site): void;
}
