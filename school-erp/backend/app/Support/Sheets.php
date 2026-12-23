<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Reads and writes simple spreadsheets, one row at a time. */
final class Sheets
{
    /**
     * @param  list<string>  $headings
     * @param  iterable<list<string|int|float|null>>  $rows
     */
    public static function download(string $name, array $headings, iterable $rows): BinaryFileResponse
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'sheet');
        self::write($path, $headings, $rows);

        return response()->download($path, $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store, private',
        ])->deleteFileAfterSend();
    }

    /**
     * @param  list<string>  $headings
     * @param  iterable<list<string|int|float|null>>  $rows
     */
    public static function write(string $path, array $headings, iterable $rows): void
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(self::row($headings, new Style(fontBold: true)));

        foreach ($rows as $row) {
            $writer->addRow(self::row($row));
        }

        $writer->close();
    }

    /**
     * @return iterable<int, list<string>> trimmed text by line number; dates as Y-m-d
     */
    public static function read(string $path, bool $csv): iterable
    {
        $reader = $csv ? new CsvReader : new XlsxReader;
        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $line => $row) {
                    $values = $row->toArray();
                    $width = $values === [] ? 0 : max(array_keys($values)) + 1;

                    // Empty cells may be missing from the file; keep every value under its own heading.
                    yield $line => array_map(static fn (int $index): string => self::text($values[$index] ?? null), $width === 0 ? [] : range(0, $width - 1));
                }

                break; // only the first sheet
            }
        } finally {
            $reader->close();
        }
    }

    public static function isCsv(UploadedFile $file): bool
    {
        return strtolower($file->getClientOriginalExtension()) === 'csv';
    }

    /** @param list<string|int|float|null> $values */
    private static function row(array $values, ?Style $style = null): Row
    {
        // Text stays text: a name such as "=1+1" must never become a formula in someone's Excel.
        return new Row(array_map(static fn (string|int|float|null $value): Cell => Cell::fromValue($value, $style, detectFormulas: false), $values));
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_float($value) && floor($value) === $value => number_format($value, 0, '', ''),
            is_scalar($value) => trim((string) $value),
            default => '',
        };
    }
}
