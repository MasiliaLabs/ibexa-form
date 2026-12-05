<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Mail;

use Ibexa\Core\MVC\Symfony\Locale\LocaleConverterInterface;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\IbexaFormBuilder\Settings\MailSettings;

/**
 * The texts that a site wrote for its mails, in the language of the mail. The texts are by language (`en`, `fr`); a key that the language
 * has not written is taken from the next language: those of the site, then English. What nobody wrote is not here: the template keeps
 * the translation of the package.
 *
 * @internal
 */
final readonly class MailTexts
{
    public function __construct(private LocaleConverterInterface $locales)
    {
    }

    /** The locale of the translator for a language of Ibexa (`fre-FR` is `fr_FR`) */
    public function locale(string $languageCode): string
    {
        $posix = $this->locales->convertToPOSIX($languageCode);

        return is_string($posix) && $posix !== '' ? $posix : 'en';
    }

    /** The code of the language alone (`fre-FR` is `fr`), as the texts are kept */
    public function iso(string $languageCode): string
    {
        return strtolower(explode('_', $this->locale($languageCode))[0]);
    }

    /**
     * @param array<string, array<string, string>> $texts by language, then by key
     *
     * @return array<string, string> the texts of the mail, by key (only the ones that are written)
     */
    public function pick(array $texts, string $languageCode, ?Site $site = null): array
    {
        $order = [$this->iso($languageCode)];
        foreach ($site?->languages() ?? [] as $language) {
            $order[] = $this->iso($language);
        }
        $order[] = 'en';

        $picked = [];
        foreach (MailSettings::TEXT_KEYS as $key) {
            foreach (array_unique($order) as $language) {
                $text = trim($texts[$language][$key] ?? '');
                if ($text !== '') {
                    $picked[$key] = $text;
                    break;
                }
            }
        }

        return $picked;
    }
}
