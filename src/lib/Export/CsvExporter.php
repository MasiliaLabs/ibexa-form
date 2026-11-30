<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Export;

use Generator;
use RuntimeException;

/**
 * Lines of a CSV file, one at a time (the whole file is never in memory). A cell that a spreadsheet would run as a formula (it starts
 * with `=`, `+`, `-`, `@`, a tab or a return) is written as text: what a visitor typed in a public form must not be able to run
 * on the computer of the person who opens the export.
 *
 * @internal
 */
final class CsvExporter
{
    /** What opens the file so that a spreadsheet reads it as UTF-8. */
    public const string BOM = "\xEF\xBB\xBF";

    /**
     * @param list<string>                          $headers
     * @param iterable<list<string|int|float|null>> $rows
     *
     * @return Generator<int, string> The lines, each with its line end
     */
    public function lines(array $headers, iterable $rows): Generator
    {
        yield $this->line($headers);
        foreach ($rows as $row) {
            yield $this->line($row);
        }
    }

    public static function cell(string|int|float|null $value): string
    {
        $cell = (string) $value;

        return $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$cell : $cell;
    }

    /** @param list<string|int|float|null> $cells */
    private function line(array $cells): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('A line of the export cannot be built.');
        }
        fputcsv($handle, array_map(self::cell(...), $cells), ',', '"', '', "\r\n");
        rewind($handle);
        $line = stream_get_contents($handle);
        fclose($handle);

        return $line === false ? '' : $line;
    }
}
