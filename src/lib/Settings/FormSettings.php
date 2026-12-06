<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Settings;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Masilia\IbexaForm\FieldKind\FileKind;

/**
 * The settings of the forms for the site being served. Each is a parameter of the namespace "masilia_ibexa_form" (the config
 * resolver of Ibexa gives the value of the siteaccess, else of its group, else of "default"); a setting that nobody says keeps the
 * default written here.
 *
 * @internal
 */
final readonly class FormSettings
{
    private const string NAMESPACE = 'masilia_ibexa_form';
    public const string DEFAULT_FORM_THEME = '@ibexadesign/masilia_form/form_theme.html.twig';
    private const int MEGABYTE = 1024 * 1024;

    public function __construct(private ConfigResolverInterface $config)
    {
    }

    private function setting(string $name, mixed $default = null, ?string $scope = null): mixed
    {
        return $this->config->hasParameter($name, self::NAMESPACE, $scope) ? $this->config->getParameter($name, self::NAMESPACE, $scope) : $default;
    }

    public function enabled(): bool
    {
        return (bool) $this->setting('enabled', true);
    }

    /** The Twig form theme of the forms. */
    public function formTheme(): string
    {
        $theme = $this->setting('form_theme');

        return is_string($theme) && $theme !== '' ? $theme : self::DEFAULT_FORM_THEME;
    }

    public function fromAddress(): ?string
    {
        $address = $this->setting('from_address');

        return is_string($address) && $address !== '' ? $address : null;
    }

    public function adminNotification(): bool
    {
        return (bool) $this->setting('admin_notification', false);
    }

    /** The most values a submission may carry. */
    public function maxFields(): int
    {
        return $this->positive('limits.max_fields', 60);
    }

    /** The most characters in one value. */
    public function maxLength(): int
    {
        return $this->positive('limits.max_length', 5000);
    }

    /** What a file may weigh, in bytes. */
    public function uploadMaxSize(): int
    {
        return $this->positive('uploads.max_size', 5) * self::MEGABYTE;
    }

    /** @return list<string> */
    public function uploadMimeTypes(): array
    {
        $types = $this->setting('uploads.mime_types');
        $types = is_array($types) ? array_values(array_filter($types, static fn (mixed $type): bool => is_string($type) && $type !== '')) : [];

        return $types === [] ? FileKind::DEFAULT_MIME_TYPES : $types;
    }

    /** The files up to this size (in bytes) are attached to the mail. */
    public function attachMaxSize(): int
    {
        $megabytes = $this->setting('mail.attach_max_size', 5);

        return is_numeric($megabytes) ? max(0, (int) $megabytes) * self::MEGABYTE : 5 * self::MEGABYTE;
    }

    /** The keys of `mail.tokens` and what the mails look like when a site says nothing. A key that is not said keeps its default. */
    public const array MAIL_TOKENS = [
        'name' => '',
        'logo' => '',
        'hero' => '',
        'primary' => '#1f4e79',
        'contrast' => '#ffffff',
        'accent' => '',
        'text' => '#1c2430',
        'muted' => '#5b6575',
        'background' => '#f3f4f6',
        'surface' => '#ffffff',
        'font' => "-apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif",
        'heading_font' => "Georgia, 'Times New Roman', serif",
        'radius' => '16px',
    ];

    /**
     * How the mails of the site look, key by key (a site says the keys it changes, the rest is the default). For the siteaccess that is
     * given (the admin asks for a site that it does not serve), else for the one being served.
     *
     * @return array{name: string, logo: string, hero: string, primary: string, contrast: string, accent: string, text: string, muted: string, background: string, surface: string, font: string, heading_font: string, radius: string}
     */
    public function mailTokens(?string $siteaccess = null): array
    {
        $tokens = [];
        foreach (self::MAIL_TOKENS as $key => $default) {
            $value = $this->setting('mail.tokens.'.$key, null, $siteaccess);
            // a text, even an empty one for the keys that may be (no name, no logo, no accent); the others fall back when it is empty
            $tokens[$key] = is_string($value) && ($value !== '' || $default === '') ? $value : $default;
        }

        /** @var array{name: string, logo: string, hero: string, primary: string, contrast: string, accent: string, text: string, muted: string, background: string, surface: string, font: string, heading_font: string, radius: string} $tokens */
        return $tokens;
    }

    /** The variation of the image that a site picked as the logo of its mails */
    public function logoVariation(?string $siteaccess = null): string
    {
        return $this->variation('mail.logo_variation', 'large', $siteaccess);
    }

    /** The variation of the image that a site picked to be behind the title of its mails */
    public function heroVariation(?string $siteaccess = null): string
    {
        return $this->variation('mail.hero_variation', 'original', $siteaccess);
    }

    private function variation(string $name, string $default, ?string $siteaccess): string
    {
        $value = $this->setting($name, null, $siteaccess);

        return is_string($value) && preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $value) === 1 ? $value : $default;
    }

    /** After how many days the submissions are deleted; null when they are kept. For a siteaccess that is not the one being served, when it is given. */
    public function retentionDays(?string $siteaccess = null): ?int
    {
        $days = $this->setting('retention_days', null, $siteaccess);

        return is_numeric($days) && (int) $days > 0 ? (int) $days : null;
    }

    public function paginationLimit(): int
    {
        return $this->positive('pagination.limit', 25);
    }

    /** @return array{limit: int, interval: string}|null The rate limit of the submissions; null when nothing is limited */
    public function rateLimit(): ?array
    {
        $limit = $this->setting('rate_limit.limit');
        $interval = $this->setting('rate_limit.interval');

        return is_numeric($limit) && (int) $limit > 0 && is_string($interval) && $interval !== '' ? ['limit' => (int) $limit, 'interval' => $interval] : null;
    }

    /** The secret that signs the challenges of the anti-spam question; null when the site does not say one (one is derived from the secret of the application). */
    public function spamSecret(): ?string
    {
        $secret = $this->setting('spam.secret');

        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    /** How hard the challenge is: the iterations of the key derivation that the browser of the visitor runs (about 256 times on average). */
    public function challengeCost(): int
    {
        return $this->positive('spam.challenge.cost', 5000);
    }

    /** For how many seconds a challenge may be answered once it was given. */
    public function challengeLifetime(): int
    {
        return $this->positive('spam.challenge.expires', 3600);
    }

    /** The seconds that must pass between the challenge and the submission: a robot that sends at once is told to wait. */
    public function challengeMinSeconds(): int
    {
        $seconds = $this->setting('spam.challenge.min_seconds', 2);

        return max(0, is_numeric($seconds) ? (int) $seconds : 2);
    }

    /** The most links the text answers of a form may hold; null when they are not counted. */
    public function maxLinks(): ?int
    {
        $max = $this->setting('spam.max_links');

        return is_numeric($max) && (int) $max >= 0 ? (int) $max : null;
    }

    /** @return list<string> The words and phrases that a text answer may not hold */
    public function blockedWords(): array
    {
        $words = $this->setting('spam.blocked_words', []);

        return is_array($words) ? array_values(array_filter($words, static fn (mixed $word): bool => is_string($word) && trim($word) !== '')) : [];
    }

    /** @return int<1, max> */
    private function positive(string $name, int $default): int
    {
        $value = $this->setting($name, $default);

        return max(1, is_numeric($value) ? (int) $value : $default);
    }
}
