<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Protection;

use Symfony\Component\String\UnicodeString;

/**
 * What the text of a submission says of its sender, without asking anything of them: how many links it holds and whether it holds a
 * word the site does not want. Nothing is on unless the site says so.
 *
 * @internal
 */
final readonly class SpamSignals
{
    private const string LINK = '~(?:https?://|www\.)[^\s<>"\']+~iu';

    /** @param list<string> $blockedWords */
    public function __construct(private ?int $maxLinks = null, private array $blockedWords = [])
    {
    }

    /**
     * @param list<string> $texts The text answers of the submission
     *
     * @return array{message: string, parameters: array<string, string>}|null Why the submission is refused (a translation key and its parameters); null when nothing is wrong
     */
    public function check(array $texts): ?array
    {
        if ($this->maxLinks !== null) {
            $links = 0;
            foreach ($texts as $text) {
                $links += (int) preg_match_all(self::LINK, $text);
            }
            if ($links > $this->maxLinks) {
                return ['message' => 'spam.too_many_links', 'parameters' => ['%max%' => (string) $this->maxLinks]];
            }
        }

        foreach ($this->blockedWords as $word) {
            $needle = self::fold($word);
            if ($needle === '') {
                continue;
            }
            foreach ($texts as $text) {
                if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($needle, '/').'(?![\p{L}\p{N}])/u', self::fold($text)) === 1) {
                    return ['message' => 'spam.blocked_word', 'parameters' => []];
                }
            }
        }

        return null;
    }

    /** Lower case, without the marks of the accents: "Crédit" and "credit" are the same word. */
    private static function fold(string $text): string
    {
        return (new UnicodeString(trim($text)))->normalize(UnicodeString::NFD)->replaceMatches('/\p{Mn}+/u', '')->lower()->toString();
    }
}
