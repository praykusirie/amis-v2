<?php

namespace App\Modules\Imports\Support;

use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

class FileParser
{
    /**
     * Parse a CSV or XLSX file into an array of rows, each row keyed by header name.
     * Strips UTF-8 BOM. Detects CSV delimiter automatically.
     *
     * @return array{headers: string[], rows: array<int, array<string,string>>}
     *
     * @throws \RuntimeException if the file is unreadable or has no headers
     */
    public static function parse(string $path, string $extension): array
    {
        return strtolower($extension) === 'xlsx'
            ? self::parseXlsx($path)
            : self::parseCsv($path);
    }

    /** @return array{headers: string[], rows: array<int, array<string, string>>} */
    private static function parseCsv(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException('Cannot read file.');
        }

        // Strip UTF-8 BOM
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        // Detect delimiter: sniff first 1KB
        $sample = substr($raw, 0, 1024);
        $delimiter = substr_count($sample, ';') > substr_count($sample, ',') ? ';' : ',';

        // Write stripped content to a temp file so the reader can open it
        $tmp = tempnam(sys_get_temp_dir(), 'import_');
        file_put_contents($tmp, $raw);

        $options = new CsvOptions;
        $options->FIELD_DELIMITER = $delimiter;

        $reader = new CsvReader($options);
        $reader->open($tmp);

        $result = self::extractRowsFromReader($reader);
        $reader->close();
        @unlink($tmp);

        return $result;
    }

    /** @return array{headers: string[], rows: array<int, array<string, string>>} */
    private static function parseXlsx(string $path): array
    {
        $reader = new XlsxReader;
        $reader->open($path);
        $result = self::extractRowsFromReader($reader);
        $reader->close();

        return $result;
    }

    /**
     * @param  CsvReader|XlsxReader  $reader
     * @return array{headers: string[], rows: array<int, array<string,string>>}
     */
    private static function extractRowsFromReader($reader): array
    {
        $headers = null;
        $rows = [];
        $rowNumber = 0;

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells = array_map(
                    function ($cell) {
                        $v = $cell->getValue();
                        if ($v instanceof \DateTimeInterface) {
                            return $v->format('Y-m-d');
                        }

                        return (string) $v;
                    },
                    $row->getCells()
                );

                if ($headers === null) {
                    $headers = array_map('trim', $cells);

                    continue;
                }

                // Skip fully empty rows
                if (empty(array_filter($cells, fn ($v) => trim($v) !== ''))) {
                    continue;
                }

                // Pad to header length
                $cells = array_pad($cells, count($headers), '');
                $rowNumber++;
                $rows[$rowNumber] = array_combine($headers, $cells);
            }
            break; // first sheet only
        }

        if ($headers === null) {
            throw new \RuntimeException('File has no headers.');
        }

        return ['headers' => $headers, 'rows' => $rows];
    }
}
