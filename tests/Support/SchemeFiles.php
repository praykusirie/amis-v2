<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/** Real .xlsx and .csv bytes for the scheme upload tests. Teacher-style column labels, no real data. */
trait SchemeFiles
{
    public const SECONDARY = ['Week/Date', 'Topic/Unit', 'Objective', 'Activities', 'Resources/Reference', 'Remarks/Reflection'];

    public const PRIMARY = ['Week', 'Day', 'Topic', 'Subtopic', 'Lesson Objectives', 'Resources/Materials', 'Activities (CW / HW / Project)', 'Assessment Notes', 'Remarks'];

    /** @param  list<list<string|int>>  $rows  the first row is the header */
    protected function xlsx(array $rows, string $name = 'scheme.xlsx'): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'sx');
        $writer = new Writer;
        $writer->openToFile($path);
        foreach ($rows as $r) {
            $writer->addRow(Row::fromValues($r));
        }
        $writer->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    /** @param  list<list<string>>  $rows */
    protected function csv(array $rows, string $name = 'scheme.csv', string $delimiter = ',', bool $bom = false): UploadedFile
    {
        $lines = array_map(fn (array $r) => implode($delimiter, array_map(fn ($c) => '"'.str_replace('"', '""', (string) $c).'"', $r)), $rows);

        return UploadedFile::fake()->createWithContent($name, ($bom ? "\xEF\xBB\xBF" : '').implode("\n", $lines)."\n");
    }
}
