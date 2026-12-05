<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Mail;

use Doctrine\DBAL\Exception as DbalException;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Masilia\IbexaFormBuilder\Settings\MailSettings;
use Masilia\IbexaFormBuilder\Settings\MailSettingsStore;
use Masilia\IbexaFormBuilder\Settings\MailTokenRules;
use Masilia\IbexaFormBuilder\Site\SiteScope;
use Psr\Log\LoggerInterface;

/**
 * How the mails of a site look, from the three places that say it: what the admin set for the site, the config of the site (YAML, by
 * siteaccess or group), and the defaults of the package, in that order. The admin's values are checked again here, because they go into
 * the style of the mail unescaped.
 *
 * @internal
 */
final readonly class MailLook
{
    /** The tokens that may be empty: no name, no logo, no image, no accent */
    private const array MAY_BE_EMPTY = ['name', 'logo', 'hero', 'accent'];

    public function __construct(
        private FormBuilderSettings $settings,
        private MailSettingsStore $store,
        private MailImages $images,
        private MailTexts $texts,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param string|null       $siteaccess the siteaccess that speaks for the site (the one being served); the first front siteaccess of the site otherwise
     * @param MailSettings|null $draft      settings not saved yet, for a preview: they are used in place of the ones of the store
     */
    public function view(Site $site, string $languageCode, ?string $siteaccess = null, ?MailSettings $draft = null): MailView
    {
        $siteaccess ??= SiteScope::front($site);
        $set = $draft ?? $this->stored($site);

        $tokens = $this->settings->mailTokens($siteaccess);
        if ($set === null) {
            return new MailView($tokens, []);
        }

        foreach ($set->tokens as $key => $value) {
            $problem = MailTokenRules::problem($key, $value);
            if ($problem !== null) {
                $this->logger->warning('The setting "{key}" of the mails of the site {site} is not used: {problem}', ['key' => $key, 'site' => $site->identifier, 'problem' => $problem]);
                continue;
            }
            if ($value !== '' || in_array($key, self::MAY_BE_EMPTY, true)) {
                $tokens[$key] = $value;
            }
        }

        $tokens = $this->withImages($site, $set, $tokens, $siteaccess);

        return new MailView($tokens, $this->texts->pick($set->texts, $languageCode, $site));
    }

    /** An address made from a content goes into the style of the mail like any other value: it passes the same rules, or it is not used. */
    private function checked(Site $site, string $key, ?string $address): ?string
    {
        if ($address === null) {
            return null;
        }
        $problem = MailTokenRules::problem($key, $address);
        if ($problem !== null) {
            $this->logger->warning('The address of the image "{key}" of the mails of the site {site} is not used: {problem}', ['key' => $key, 'site' => $site->identifier, 'problem' => $problem]);

            return null;
        }

        return $address;
    }

    /** What the admin set; the config alone when the table cannot be read (an update that came before its migration must not stop the mails) */
    private function stored(Site $site): ?MailSettings
    {
        try {
            return $this->store->find($site->identifier);
        } catch (DbalException $e) {
            $this->logger->error('The settings of the mails of the site {site} cannot be read (is the migration of masilia_form_mail_settings done?): {message}', ['site' => $site->identifier, 'message' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @param array<string, string> $tokens
     *
     * @return array<string, string>
     */
    private function withImages(Site $site, MailSettings $set, array $tokens, ?string $siteaccess): array
    {
        if ($set->logo !== null) {
            $logo = $this->checked($site, 'logo', $this->images->url($site, $set->logo, $this->settings->logoVariation($siteaccess)));
            if ($logo !== null) {
                $tokens['logo'] = $logo;
            }
        }

        switch ($set->heroSource) {
            case MailSettings::HERO_NONE:
                $tokens['hero'] = '';
                break;
            case MailSettings::HERO_RINGS:
                $tokens['hero'] = $this->images->rings($site) ?? $tokens['hero'];
                break;
            case MailSettings::HERO_CONTENT:
                $hero = $set->hero === null ? null : $this->checked($site, 'hero', $this->images->url($site, $set->hero, $this->settings->heroVariation($siteaccess)));
                $tokens['hero'] = $hero ?? $tokens['hero'];
                break;
        }

        return $tokens;
    }
}
