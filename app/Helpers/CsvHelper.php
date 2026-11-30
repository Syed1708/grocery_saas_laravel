<?php

namespace App\Helpers;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Safe CSV streaming (port of grocery-pos-saas lib/csv.ts).
 *
 * Cells are escaped for quotes/commas/newlines and formula injection
 * (= + - @) is neutralised so exported files cannot execute in a spreadsheet.
 */
class CsvHelper
{
    /**
     * Build a downloadable CSV response.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public static function stream(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        $filename = str_ends_with($filename, '.csv') ? $filename : $filename.'.csv';

        return response()->streamDownload(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'wb');

            // UTF-8 BOM so Bangla text renders correctly in Excel.
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, array_map([self::class, 'cell'], $headers));

            foreach ($rows as $row) {
                fputcsv($handle, array_map([self::class, 'cell'], $row));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Escape one cell and neutralise spreadsheet formula injection.
     */
    public static function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $text = (string) $value;

        if (preg_match('/^[=+\-@]/', $text)) {
            $text = "'".$text;
        }

        return $text;
    }
}
