<?php

namespace App\Modules\Legacy\Support;

use DateTimeInterface;
use OpenSpout\Reader\XLSX\Reader;

/** Reads every tab of the primary workbook by header name (FileParser reads the first sheet only). */
class XlsxTabs
{
    /** Header names the dry run checks per tab. [PRIMARY:01_Core.js COL maps] + the user's list. */
    public const EXPECTED = [
        'Students' => ['AdmissionNo', 'FirstName', 'LastName', 'DOB', 'Gender', 'Nationality', 'ParentEmail', 'Parent1FirstName', 'Parent1LastName', 'ParentPhone', 'Parent2FirstName', 'Parent2LastName', 'Parent2Phone', 'CurrentClass', 'Track', 'Status', 'Parent2Email'],
        'Staff' => ['SchoolEmail', 'FullName', 'IsAdmin', 'IsHomeroom', 'HomeroomClass', 'AssistantClass', 'IsCPA', 'Active'],
        'Classes' => ['ClassName', 'Track', 'HomeroomTeacher', 'HomeroomEmail', 'Active'],
        'Subjects' => ['SubjectName', 'Track', 'SubjectType', 'IsActive'],
        'Staff_Subjects' => ['TeacherEmail', 'SubjectName', 'ClassName'],
        'Config' => ['Key', 'Value'],
    ];

    /** @var array<string, array{headers: list<string>, rows: list<array<string, string>>}> */
    private array $tabs = [];

    public function __construct(string $path)
    {
        if (! is_file($path)) {
            throw new LegacyRefused('FILE_NOT_FOUND');
        }
        $reader = new Reader;
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                $this->tabs[$sheet->getName()] = $this->readSheet($sheet);
            }
        } catch (LegacyRefused $e) {
            throw $e;
        } catch (\Throwable) {
            throw new LegacyRefused('FILE_UNREADABLE');
        } finally {
            $reader->close();
        }
    }

    public function has(string $tab): bool
    {
        return isset($this->tabs[$tab]);
    }

    /** @return list<string> */
    public function headers(string $tab): array
    {
        return $this->tabs[$tab]['headers'] ?? [];
    }

    /** @return list<array<string, string>> each row also has '_row' => sheet row number */
    public function rows(string $tab): array
    {
        return $this->tabs[$tab]['rows'] ?? [];
    }

    /**
     * Header names found per tab, flagged missing or unknown. Header names are not personal data.
     *
     * @param  list<string>  $tabs
     */
    public function reportHeaders(Reporter $r, array $tabs): void
    {
        foreach ($tabs as $tab) {
            if (! $this->has($tab)) {
                $r->count('tabs', 'TAB_MISSING_'.strtoupper($tab));
                $r->line("tab {$tab}: MISSING");

                continue;
            }
            $found = $this->headers($tab);
            $expected = self::EXPECTED[$tab] ?? [];
            $missing = array_values(array_diff($expected, $found));
            $unknown = array_values(array_diff($found, $expected));
            // A sheet with no real header row would print its first data row, so unknown names are shown only when most expected headers were found.
            $suspect = count($found) - count($unknown) < count($expected) / 2;
            $r->line("tab {$tab}: ".($suspect ? 'HEADER_ROW_SUSPECT (names withheld)' : 'headers=['.implode(',', $found).']')
                .($missing && ! $suspect ? ' MISSING=['.implode(',', $missing).']' : '')
                .($unknown && ! $suspect ? ' UNKNOWN=['.implode(',', $unknown).']' : ''));
            foreach ($missing as $m) {
                $r->count('headers', 'HEADER_MISSING');
            }
            foreach ($unknown as $u) {
                $r->count('headers', 'HEADER_UNKNOWN');
            }
        }
    }

    /** @return array{headers: list<string>, rows: list<array<string, string>>} */
    private function readSheet(mixed $sheet): array
    {
        $headers = null;
        $rows = [];
        $n = 0;
        foreach ($sheet->getRowIterator() as $row) {
            $n++;
            $cells = array_map(fn ($c) => self::cell($c->getValue()), $row->getCells());
            if ($headers === null) {
                if (count(array_filter($cells, fn ($v) => $v !== '')) === 0) {
                    continue;
                }
                $headers = array_map('trim', $cells);

                continue;
            }
            if (count(array_filter($cells, fn ($v) => trim($v) !== '')) === 0) {
                continue;
            }
            $assoc = ['_row' => (string) $n];
            foreach ($headers as $i => $h) {
                if ($h !== '') {
                    $assoc[$h] = trim($cells[$i] ?? '');
                }
            }
            $rows[] = $assoc;
        }

        return ['headers' => array_values(array_filter($headers ?? [], fn ($h) => $h !== '')), 'rows' => $rows];
    }

    private static function cell(mixed $v): string
    {
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        if (is_bool($v)) {
            return $v ? 'TRUE' : 'FALSE';
        }
        if (is_float($v)) {
            return rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.');
        }

        return (string) $v;
    }
}
