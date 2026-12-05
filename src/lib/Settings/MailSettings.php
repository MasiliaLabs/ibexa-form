<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Settings;

/**
 * What the admin has set for the mails of one site: the keys of `mail.tokens` it changed, the texts by language, and the images (the
 * identifiers of contents, never addresses: an address is made when a mail is sent). A key that is not there is the config of the site,
 * then the default of the package.
 *
 * @internal
 */
final readonly class MailSettings
{
    public const string HERO_NONE = 'none';
    public const string HERO_RINGS = 'rings';
    public const string HERO_CONTENT = 'content';

    /** The texts a site may write, by language: what is empty keeps the translation of the package */
    public const array TEXT_KEYS = ['tagline', 'copyright', 'team_footer', 'recap_intro', 'recap_footer'];

    /**
     * @param array<string, string>                $tokens     the keys of `mail.tokens` that the site changed
     * @param array<string, array<string, string>> $texts      by language code (`en`, `fr`), then by key
     * @param int|null                             $logo       the content that is the logo
     * @param string|null                          $heroSource none, rings, content; null when the site did not say
     * @param int|null                             $hero       the content behind the title, when the source is content
     */
    public function __construct(
        public string $site,
        public array $tokens = [],
        public array $texts = [],
        public ?int $logo = null,
        public ?string $heroSource = null,
        public ?int $hero = null,
        public ?int $updatedAt = null,
        public ?int $updatedBy = null,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->tokens === [] && $this->texts === [] && $this->logo === null && $this->heroSource === null && $this->hero === null;
    }
}
