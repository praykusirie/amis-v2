<?php

namespace App\Modules\Planning\Support;

use App\Modules\Planning\Exceptions\SchemeImportException;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Reads the first sheet of a .xlsx or .csv into text cells. Cells are always text: nothing is evaluated, so a value that starts with = + - or @ stays what
 * the teacher typed. At most 400 rows, 30 columns and 20 seconds; a file past any of them is refused, never half read.
 */
final class SchemeFileReader
{
    public const MAX_ROWS = 400;

    public const MAX_COLS = 30;

    public const MAX_SECONDS = 20;

    /** @return array{headers: list<string>, rows: list<array{line: int, cells: list<string>}>} */
    public static function read(string $path, string $ext): array
    {
        $deadline = microtime(true) + self::MAX_SECONDS;
        $tmp = null;
        try {
            if (strtolower($ext) === 'csv') {
                [$reader, $tmp] = self::csv($path);
            } else {
                $reader = new XlsxReader;
                $reader->open($path);
            }

            return self::collect($reader, $deadline);
        } catch (SchemeImportException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new SchemeImportException('This file could not be read. Save it again as .xlsx or CSV and try again.');
        } finally {
            if ($tmp !== null) {
                @unlink($tmp);
            }
        }
    }

    /** @return array{0: CsvReader, 1: string} */
    private static function csv(string $path): array
    {
        $raw = (string) file_get_contents($path);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }
        $sample = substr($raw, 0, 1024);
        $options = new CsvOptions;
        $options->FIELD_DELIMITER = substr_count($sample, ';') > substr_count($sample, ',') ? ';' : ',';
        $tmp = (string) tempnam(sys_get_temp_dir(), 'scheme_');
        file_put_contents($tmp, $raw);
        $reader = new CsvReader($options);
        $reader->open($tmp);

        return [$reader, $tmp];
    }

    /**
     * @param  CsvReader|XlsxReader  $reader
     * @return array{headers: list<string>, rows: list<array{line: int, cells: list<string>}>}
     */
    private static function collect($reader, float $deadline): array
    {
        $headers = null;
        $rows = [];
        $line = 0;
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                if (microtime(true) > $deadline) {
                    throw new SchemeImportException('This file took too long to read. Remove extra sheets, images and empty rows, then try again.');
                }
                $line++;
                $cells = array_map(fn ($c) => self::text($c->getValue()), array_slice($row->getCells(), 0, self::MAX_COLS));
                if (trim(implode('', $cells)) === '') {
                    continue;
                }
                if ($headers === null) {
                    $headers = array_map(fn (string $h) => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $h)), 0, 80), $cells);

                    continue;
                }
                if (count($rows) >= self::MAX_ROWS) {
                    throw new SchemeImportException('The file has more than '.self::MAX_ROWS.' rows. Split it, for example one file per term.');
                }
                $rows[] = ['line' => $line, 'cells' => array_pad($cells, count($headers), '')];
            }
            break; // first sheet only
        }
        $reader->close();
        if ($headers === null) {
            throw new SchemeImportException('The file is empty. The first row must hold the column names.');
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => (string) (int) $value,
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            default => is_scalar($value) ? (string) $value : '',
        };
    }
}
