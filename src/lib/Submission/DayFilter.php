<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Submission;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A day typed in a filter of the list of the submissions, as an instant (UTC).
 *
 * Two forms are read. The range picker of the admin of Ibexa writes the instant (Unix time, in seconds) at which each picked day starts
 * in the time zone of the user: the start of the range is that instant, and the end of the range is the end of the day that starts at the
 * instant that it writes. A link made by hand, or an old one, has `YYYY-MM-DD` (the day in UTC).
 *
 * @internal
 */
final class DayFilter
{
    private const int DAY = 86400;

    /** The first instant of the range: the day (or the instant) given, nothing for what is not one. */
    public static function start(string $text): ?DateTimeImmutable
    {
        return self::instant($text);
    }

    /** The last instant of the range: the end of the day (or of the day that starts at the instant) given, nothing for what is not one. */
    public static function end(string $text): ?DateTimeImmutable
    {
        $start = self::instant($text);

        return $start?->setTimestamp($start->getTimestamp() + self::DAY - 1);
    }

    private static function instant(string $text): ?DateTimeImmutable
    {
        if (preg_match('/^\d{1,11}$/', $text) === 1) {
            return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->setTimestamp((int) $text);
        }

        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $text, new DateTimeZone('UTC'));

        return $day !== false && $day->format('Y-m-d') === $text ? $day : null;
    }
}
