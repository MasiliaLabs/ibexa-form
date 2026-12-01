<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Submission;

use Masilia\IbexaFormBuilder\Submission\DayFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DayFilterTest extends TestCase
{
    public function testTheRangePickerWritesTheInstantAtWhichTheDayStarts(): void
    {
        // 2026-06-01 00:00 in a zone one hour ahead of UTC is 2026-05-31 23:00 UTC
        $instant = (string) gmmktime(23, 0, 0, 5, 31, 2026);

        self::assertSame($instant, (string) DayFilter::start($instant)?->getTimestamp());
        self::assertSame('2026-05-31 23:00:00', DayFilter::start($instant)?->format('Y-m-d H:i:s'));
        self::assertSame('UTC', DayFilter::start($instant)?->getTimezone()->getName());
    }

    public function testTheEndOfTheRangeIsTheEndOfTheDayThatStartsAtTheInstant(): void
    {
        $instant = (string) gmmktime(23, 0, 0, 5, 31, 2026);

        self::assertSame('2026-06-01 22:59:59', DayFilter::end($instant)?->format('Y-m-d H:i:s'), 'the whole of the last day is in the range');
    }

    public function testADayTypedByHandIsTheDayInUtc(): void
    {
        self::assertSame('2026-06-01 00:00:00', DayFilter::start('2026-06-01')?->format('Y-m-d H:i:s'));
        self::assertSame('2026-06-01 23:59:59', DayFilter::end('2026-06-01')?->format('Y-m-d H:i:s'));
    }

    /** @return array<string, array{string}> */
    public static function notDays(): array
    {
        return [
            'nothing' => [''],
            'a word' => ['yesterday'],
            'a day that does not exist' => ['2026-02-30'],
            'a day with the time' => ['2026-06-01 10:00'],
            'a negative instant' => ['-5'],
            'an instant with a decimal' => ['1780000000.5'],
            'an instant that is not one' => ['99999999999999'],
        ];
    }

    #[DataProvider('notDays')]
    public function testWhatIsNotADayIsNothing(string $text): void
    {
        self::assertNull(DayFilter::start($text));
        self::assertNull(DayFilter::end($text));
    }
}
