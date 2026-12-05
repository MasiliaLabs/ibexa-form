<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Admin;

use Doctrine\DBAL\Exception as DbalException;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\IbexaFormBuilder\Mail\MailImages;
use Masilia\IbexaFormBuilder\Mail\MailTexts;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Masilia\IbexaFormBuilder\Settings\MailSettings;
use Masilia\IbexaFormBuilder\Settings\MailSettingsStore;
use Masilia\IbexaFormBuilder\Settings\MailTokenRules;
use Masilia\IbexaFormBuilder\Site\SiteScope;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What the admin page reads and writes for the mails of a site. A value sent by the page is checked here before it is kept: the tokens go
 * into the style of a mail, the images must be contents of images that the person may read, the texts must be short plain texts.
 *
 * @internal
 */
final readonly class MailSettingsEditor
{
    private const int TEXT_MAX = 300;

    public function __construct(
        private MailSettingsStore $store,
        private MailImageInfo $images,
        private FormBuilderSettings $settings,
        private MailTexts $texts,
        private MailImages $mailImages,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * The page of a site: what is set, what the mails are without it (the config and the defaults), the languages of the site and what
     * each text is when it is empty.
     *
     * @return array<string, mixed>
     */
    public function document(Site $site): array
    {
        $set = $this->store->find($site->identifier);

        return [
            'site' => ['identifier' => $site->identifier, 'name' => $site->name, 'design' => $site->design],
            'languages' => $this->languages($site),
            'saved' => $set !== null,
            'updatedAt' => $set?->updatedAt,
            // what the mails are when nothing is set here: the config of the site, then the defaults of the package
            'base' => $this->settings->mailTokens(SiteScope::front($site)),
            'rings' => $this->mailImages->rings($site),
            'tokens' => $set->tokens ?? [],
            'texts' => $set->texts ?? [],
            'textDefaults' => $this->textDefaults($site),
            'logo' => $set?->logo === null ? null : $this->images->ofSaved($set->logo),
            'hero' => [
                'source' => $set?->heroSource,
                'image' => $set?->hero === null ? null : $this->images->ofSaved($set->hero),
            ],
        ];
    }

    /**
     * Checks what the page sent and gives what it means; nothing is written.
     *
     * @param array<mixed> $body `{tokens: {}, texts: {lang: {key: text}}, logo: int|null, hero: {source: string|null, contentId: int|null}}`
     *
     * @throws InvalidMailSettings
     */
    public function parse(Site $site, array $body, ?int $userId = null): MailSettings
    {
        $problems = [];
        $saved = $this->store->find($site->identifier);
        $tokens = $this->tokens($body['tokens'] ?? [], $problems);
        $texts = $this->textsOf($site, $body['texts'] ?? [], $problems);
        $logo = $this->image($body['logo'] ?? null, 'logo', $problems, $saved?->logo);

        $hero = is_array($body['hero'] ?? null) ? $body['hero'] : [];
        $source = $hero['source'] ?? null;
        $heroImage = null;
        if ($source !== null && !in_array($source, [MailSettings::HERO_NONE, MailSettings::HERO_RINGS, MailSettings::HERO_CONTENT], true)) {
            $problems[] = ['path' => 'hero.source', 'message' => 'The image of the band is none, the rings or an image of the content.'];
            $source = null;
        }
        if ($source === MailSettings::HERO_CONTENT) {
            $heroImage = $this->image($hero['contentId'] ?? null, 'hero.contentId', $problems, $saved?->hero);
            if ($heroImage === null && !self::hasProblemAt($problems, 'hero.contentId')) {
                $problems[] = ['path' => 'hero.contentId', 'message' => 'Pick the image of the band.'];
            }
        }

        if ($problems !== []) {
            throw new InvalidMailSettings($problems);
        }

        return new MailSettings($site->identifier, $tokens, $texts, $logo, is_string($source) ? $source : null, $heroImage, time(), $userId);
    }

    /**
     * @param array<mixed> $body as for `parse()`
     *
     * @throws InvalidMailSettings
     */
    public function save(Site $site, array $body, ?int $userId): MailSettings
    {
        $settings = $this->parse($site, $body, $userId);
        $this->store->save($settings);

        return $settings;
    }

    /** Whether the admin has set something for the site */
    public function hasSettings(Site $site): bool
    {
        try {
            return $this->store->find($site->identifier) !== null;
        } catch (DbalException) {
            // the table is not there yet: the list says so by showing no site as set, and the page of a site fails with the reason
            return false;
        }
    }

    /** The site goes back to its config and the defaults of the package */
    public function reset(Site $site): void
    {
        $this->store->delete($site->identifier);
    }

    /**
     * @param list<array{path: string, message: string}> $problems
     *
     * @return array<string, string>
     */
    private function tokens(mixed $sent, array &$problems): array
    {
        if (!is_array($sent)) {
            $problems[] = ['path' => 'tokens', 'message' => 'The settings of the look are an object.'];

            return [];
        }
        $tokens = [];
        foreach ($sent as $key => $value) {
            // nothing written is not a setting: the site then has what the config and the package say
            if ($value === '' || $value === null) {
                continue;
            }
            $problem = match (true) {
                !is_string($key) => 'Not a setting.',
                $key === 'logo' || $key === 'hero' => 'Pick an image of the content: an address is the config\'s.',
                default => MailTokenRules::problem($key, $value),
            };
            if ($problem !== null) {
                $problems[] = ['path' => 'tokens.'.$key, 'message' => $problem];
                continue;
            }
            $tokens[(string) $key] = (string) $value;
        }

        return $tokens;
    }

    /**
     * @param list<array{path: string, message: string}> $problems
     *
     * @return array<string, array<string, string>>
     */
    private function textsOf(Site $site, mixed $sent, array &$problems): array
    {
        if (!is_array($sent)) {
            $problems[] = ['path' => 'texts', 'message' => 'The texts are an object by language.'];

            return [];
        }
        $languages = array_column($this->languages($site), 'code');
        $texts = [];
        foreach ($sent as $language => $keys) {
            if (!is_string($language) || !in_array($language, $languages, true) || !is_array($keys)) {
                $problems[] = ['path' => 'texts.'.$language, 'message' => 'The site has no such language.'];
                continue;
            }
            foreach ($keys as $key => $text) {
                if (!is_string($key) || !in_array($key, MailSettings::TEXT_KEYS, true)) {
                    $problems[] = ['path' => 'texts.'.$language.'.'.$key, 'message' => 'Not a text of the mails.'];
                    continue;
                }
                if (!is_string($text)) {
                    $problems[] = ['path' => 'texts.'.$language.'.'.$key, 'message' => 'A text is a string.'];
                    continue;
                }
                $text = trim($text);
                if ($text === '') {
                    continue;
                }
                if (mb_strlen($text) > self::TEXT_MAX) {
                    $problems[] = ['path' => 'texts.'.$language.'.'.$key, 'message' => sprintf('A text has %d characters at most.', self::TEXT_MAX)];
                    continue;
                }
                if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $text) === 1) {
                    $problems[] = ['path' => 'texts.'.$language.'.'.$key, 'message' => 'A text is plain text.'];
                    continue;
                }
                $texts[$language][$key] = $text;
            }
        }

        return $texts;
    }

    /**
     * @param list<array{path: string, message: string}> $problems
     * @param int|null                                   $current  the image the site has now: the person who changes something else must not be stopped by an
     *                                                             image that they may not read (a colleague's choice in a subtree they do not see) or that is gone
     */
    private function image(mixed $sent, string $path, array &$problems, ?int $current = null): ?int
    {
        if ($sent === null || $sent === '') {
            return null;
        }
        if (!is_int($sent) || $sent < 1) {
            $problems[] = ['path' => $path, 'message' => 'An image is the identifier of a content.'];

            return null;
        }
        if ($sent === $current) {
            return $sent;
        }
        try {
            $this->images->of($sent);
        } catch (MailImageProblem $e) {
            $problems[] = ['path' => $path, 'message' => $e->getMessage()];

            return null;
        }

        return $sent;
    }

    /** @param list<array{path: string, message: string}> $problems */
    private static function hasProblemAt(array $problems, string $path): bool
    {
        foreach ($problems as $problem) {
            if ($problem['path'] === $path) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{code: string, ibexa: string}> the languages of the site, as the texts are kept (one for each code) */
    private function languages(Site $site): array
    {
        $languages = [];
        foreach ($site->languages() as $ibexa) {
            $languages[$this->texts->iso($ibexa)] ??= ['code' => $this->texts->iso($ibexa), 'ibexa' => $ibexa];
        }

        return $languages === [] ? [['code' => 'en', 'ibexa' => 'eng-GB']] : array_values($languages);
    }

    /**
     * What a text is when the site wrote nothing: the translation of the package in that language.
     *
     * @return array<string, array<string, string>>
     */
    private function textDefaults(Site $site): array
    {
        $defaults = [];
        foreach ($this->languages($site) as $language) {
            $locale = $this->texts->locale($language['ibexa']);
            $defaults[$language['code']] = [
                'tagline' => '',
                'copyright' => '',
                'team_footer' => $this->translator->trans('mail.footer', ['%site%' => $site->name], 'masilia_ibexa_form_builder', $locale),
                'recap_intro' => $this->translator->trans('mail.copy.intro', [], 'masilia_ibexa_form_builder_front', $locale),
                'recap_footer' => $this->translator->trans('mail.copy.footer', ['%site%' => $site->name], 'masilia_ibexa_form_builder_front', $locale),
            ];
        }

        return $defaults;
    }
}
