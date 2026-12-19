<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Reporting\Contracts\ReportSource;
use Dompdf\Dompdf;
use Dompdf\Options as PdfOptions;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/** Writes the visible columns of a report as CSV, XLSX or PDF. Rows are streamed; every text cell goes through the Sanitizer. */
final class ExportWriter
{
    /**
     * @param  list<Column>  $columns
     * @param  list<array{0: string, 1: string}>  $summary  label and value lines (report, filters, date, person)
     * @param  string  $target  a file path, or php://output to stream to the browser
     * @return int rows written
     */
    public static function write(string $format, array $columns, ReportSource $source, array $summary, string $target, string $title = 'Report'): int
    {
        return match ($format) {
            'csv' => self::csv($columns, $source, $target),
            'xlsx' => self::xlsx($columns, $source, $summary, $target),
            'pdf' => self::pdf($columns, $source, $summary, $target, $title),
            default => throw new \InvalidArgumentException('Unknown export format.'),
        };
    }

    /** @param  list<Column>  $columns */
    private static function csv(array $columns, ReportSource $source, string $target): int
    {
        $writer = new CsvWriter;
        $writer->openToFile($target);
        $writer->addRow(Row::fromValues(array_map(fn (Column $c) => Sanitizer::cell($c->label), $columns)));
        $count = 0;
        foreach ($source->rows() as $row) {
            $writer->addRow(Row::fromValues(self::values($columns, $row)));
            $count++;
        }
        $writer->close();

        return $count;
    }

    /**
     * @param  list<Column>  $columns
     * @param  list<array{0: string, 1: string}>  $summary
     */
    private static function xlsx(array $columns, ReportSource $source, array $summary, string $target): int
    {
        $writer = new XlsxWriter;
        $writer->openToFile($target);
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Report');
        $sheet->setSheetView((new SheetView)->setFreezeRow(2));

        $bold = (new Style)->setFontBold();
        $writer->addRow(Row::fromValues(array_map(fn (Column $c) => Sanitizer::cell($c->label), $columns), $bold));
        $count = 0;
        foreach ($source->rows() as $row) {
            $writer->addRow(Row::fromValues(self::values($columns, $row)));
            $count++;
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Filters');
        foreach ($summary as [$label, $value]) {
            $writer->addRow(Row::fromValues([Sanitizer::cell($label), Sanitizer::cell($value)]));
        }
        $writer->close();

        return $count;
    }

    /**
     * @param  list<Column>  $columns
     * @param  list<array{0: string, 1: string}>  $summary
     */
    private static function pdf(array $columns, ReportSource $source, array $summary, string $target, string $title): int
    {
        [$html, $count] = self::pdfHtml($columns, $source, $summary, $title);

        $options = new PdfOptions;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html);
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();
        file_put_contents($target, $pdf->output());

        return $count;
    }

    /**
     * The markup Dompdf renders, separate so the escaping can be tested (the PDF bytes are compressed).
     *
     * @param  list<Column>  $columns
     * @param  list<array{0: string, 1: string}>  $summary
     * @return array{0: string, 1: int} the HTML and the number of data rows
     */
    public static function pdfHtml(array $columns, ReportSource $source, array $summary, string $title): array
    {
        $count = 0;
        $head = '<tr>'.implode('', array_map(fn (Column $c) => '<th>'.e($c->label).'</th>', $columns)).'</tr>';
        $body = '';
        foreach ($source->rows() as $row) {
            $body .= '<tr>'.implode('', array_map(fn (Column $c) => '<td class="'.e($c->type).'">'.e((string) ($row[$c->key] ?? '')).'</td>', $columns)).'</tr>';
            $count++;
        }
        $lines = implode('', array_map(fn (array $l) => '<div><strong>'.e($l[0]).':</strong> '.e($l[1]).'</div>', $summary));
        $html = '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:9px}'
            .'h1{font-size:14px;margin:0 0 6px}.meta{margin-bottom:8px;color:#444}table{width:100%;border-collapse:collapse}'
            .'th,td{border:1px solid #999;padding:3px 4px;text-align:left}th{background:#eee}td.number{text-align:right}</style></head><body>'
            .'<h1>'.e($title).'</h1><div class="meta">'.$lines.'</div><table><thead>'.$head.'</thead><tbody>'.$body.'</tbody></table></body></html>';

        return [$html, $count];
    }

    /**
     * @param  list<Column>  $columns
     * @param  array<string, mixed>  $row
     * @return list<int|float|string>
     */
    private static function values(array $columns, array $row): array
    {
        return array_map(fn (Column $c) => Sanitizer::cell($row[$c->key] ?? null), $columns);
    }
}
