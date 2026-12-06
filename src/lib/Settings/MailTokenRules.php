<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Settings;

/**
 * What a value of `mail.tokens` may be. The values go into the style of a mail (`|raw`: escaped, a quote in a font name would break the
 * style), so they are checked everywhere they come from: when the configuration is read, when the admin saves a site, and when a saved
 * value is read back for a mail.
 *
 * @internal
 */
final class MailTokenRules
{
    private const string COLOUR = '/^#(?:[0-9a-fA-F]{3}){1,2}$/';
    private const string FONT = '/^(?:[A-Za-z0-9 ,._-]|\'[A-Za-z0-9 ,._-]*\'|"[A-Za-z0-9 ,._-]*")+$/';

    /** @var array<string, array{string, string}> the pattern (an empty value is checked apart) and the message of each key */
    private const array RULES = [
        'name' => ['/^.{0,100}$/u', 'The name of the site is a text of 100 characters at most.'],
        'logo' => ['/^(?:https?:\/\/[^\s"\'<>]+)?$/', 'The logo is the address (http or https) of an image.'],
        'hero' => ['/^(?:https?:\/\/[A-Za-z0-9._~:\/?#\[\]@!$&*+,=%-]+)?$/', 'The hero is the address (http or https) of an image.'],
        'primary' => [self::COLOUR, 'The colour of "primary" is written #rgb or #rrggbb.'],
        'contrast' => [self::COLOUR, 'The colour of "contrast" is written #rgb or #rrggbb.'],
        'accent' => ['/^(?:#(?:[0-9a-fA-F]{3}){1,2})?$/', 'The colour of "accent" is written #rgb or #rrggbb.'],
        'text' => [self::COLOUR, 'The colour of "text" is written #rgb or #rrggbb.'],
        'muted' => [self::COLOUR, 'The colour of "muted" is written #rgb or #rrggbb.'],
        'background' => [self::COLOUR, 'The colour of "background" is written #rgb or #rrggbb.'],
        'surface' => [self::COLOUR, 'The colour of "surface" is written #rgb or #rrggbb.'],
        'font' => [self::FONT, 'The font is names of fonts separated by commas.'],
        'heading_font' => [self::FONT, 'The heading font is names of fonts separated by commas.'],
        'radius' => ['/^\d{1,3}(?:\.\d+)?(?:px|rem|em)$/', 'The radius is a size: 8px or 0.5rem.'],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::RULES);
    }

    /** The pattern of a key, to be applied with the `D` modifier (a trailing new line is not part of a value). */
    public static function pattern(string $key): string
    {
        return self::RULES[$key][0].'D';
    }

    public static function message(string $key): string
    {
        return self::RULES[$key][1];
    }

    /** The message that says why the value is refused, or null when it may be written in a mail. */
    public static function problem(string $key, mixed $value): ?string
    {
        if (!isset(self::RULES[$key])) {
            return sprintf('"%s" is not a setting of the mails.', $key);
        }

        return is_string($value) && preg_match(self::pattern($key), $value) === 1 ? null : self::RULES[$key][1];
    }

    public static function valid(string $key, mixed $value): bool
    {
        return self::problem($key, $value) === null;
    }
}
