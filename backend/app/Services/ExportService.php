<?php

namespace App\Services;

use CodeIgniter\Database\ResultInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Turns a table into a PDF or Excel download. Used by the reports and by the asset list.
 *
 * $data: report (title, about, columns), rows, total, criteria (text), truncated, sums (column => total of all rows)
 */
class ExportService
{
    /** Longest list each output handles comfortably. */
    public const LIMITS = ['pdf' => 1000, 'print' => 2000, 'excel' => 20000, 'csv' => 100000];

    /** PDF and Excel files are built completely in memory; every other page stays within the limit of php.ini. */
    private const MEMORY = '512M';

    /** A PDF needs memory for every cell, so a report with many columns holds fewer rows. */
    private const PDF_CELLS = 6000;

    public function limit(string $type, int $columns): int
    {
        return $type === 'pdf' ? min(self::LIMITS['pdf'], intdiv(self::PDF_CELLS, max(1, $columns) * 50) * 50) : self::LIMITS[$type];
    }

    /** Keeps who took which data out of the system. */
    public function record(string $key, string $title, string $format, string $criteria, int $rows): void
    {
        db_connect()->table('report_export_logs')->insert([
            'user_id' => service('auth')->id(), 'report_key' => $key, 'title' => $title, 'format' => $format, 'criteria' => mb_substr($criteria, 0, 500), 'row_count' => $rows, 'ip_address' => service('request')->getIPAddress(), 'created_at' => date('Y-m-d H:i:s'),
        ]);
        service('audit')->log('report_' . ($format === 'print' ? 'printed' : 'exported'), 'reports', null, "{$title} ({$format})", null, ['filters' => $criteria, 'rows' => $rows]);
    }

    /** Plain table for other programs: one heading line, then the data. Reads line by line, so long lists need little memory. */
    public function csv(array $columns, ResultInterface $rows, string $name): ResponseInterface
    {
        $out = fopen('php://temp/maxmemory:8388608', 'w+');
        fwrite($out, "\xEF\xBB\xBF"); // tells Excel that the text is UTF-8
        fputcsv($out, array_column($columns, 0), escape: '');
        while ($row = $rows->getUnbufferedRow('array')) {
            $line = [];
            foreach ($columns as $key => [, $format]) {
                $v      = $row[$key] ?? '';
                $number = in_array($format, ['money', 'number', 'decimal'], true);
                $v      = $format === 'label' ? label((string) $v) : (string) $v;
                // A text that starts like a formula would be calculated by Excel
                $line[] = ! $number && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
            }
            fputcsv($out, $line, escape: '');
        }
        rewind($out);

        return $this->download("{$name}.csv", 'text/csv; charset=UTF-8', stream_get_contents($out));
    }

    public function pdf(array $data, string $name): ResponseInterface
    {
        ini_set('memory_limit', self::MEMORY);
        // No remote content and no PHP inside the document.
        $options = new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'tempDir' => WRITEPATH . 'cache', 'fontCache' => WRITEPATH . 'cache']);
        $pdf     = new Dompdf($options);
        $pdf->loadHtml(view('reports/pdf', $data));
        $pdf->setPaper('A4', count($data['report']['columns']) > 6 ? 'landscape' : 'portrait');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 90, $canvas->get_height() - 28, 'Page {PAGE_NUM} of {PAGE_COUNT}', null, 7, [0.4, 0.4, 0.4]);
        $canvas->page_text(30, $canvas->get_height() - 28, setting('org_short_name') . ' – ' . $data['report']['title'] . ' – ' . date('d M Y'), null, 7, [0.4, 0.4, 0.4]);

        return $this->download("{$name}.pdf", 'application/pdf', $pdf->output());
    }

    public function excel(array $data, string $name): ResponseInterface
    {
        ini_set('memory_limit', self::MEMORY);
        $book  = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle(mb_substr($data['report']['title'], 0, 31));
        $cols  = $data['report']['columns'];
        $last  = Coordinate::stringFromColumnIndex(count($cols));
        $sheet->setCellValueExplicit('A1', setting('org_name'), DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('A2', $data['report']['title'], DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('A3', $data['criteria'] . ' · Created ' . date('d M Y, H:i') . ($data['truncated'] ? " · First " . count($data['rows']) . " of {$data['total']} rows" : ''), DataType::TYPE_STRING);
        $sheet->getStyle('A1:A2')->getFont()->setBold(true)->setSize(13);

        $c = 1;
        foreach ($cols as $key => [$heading, $format]) {
            $letter = Coordinate::stringFromColumnIndex($c++);
            $sheet->setCellValueExplicit($letter . '5', $heading, DataType::TYPE_STRING);
            $sheet->getColumnDimension($letter)->setAutoSize(count($data['rows']) < 2000)->setWidth(20);
            foreach ($data['rows'] as $i => $row) {
                $v = $row[$key];
                if ($v === null || $v === '') {
                    continue;
                }
                $numeric = in_array($format, ['money', 'number', 'decimal'], true);
                // Explicit types stop texts such as "=HYPERLINK(...)" from becoming formulas.
                $sheet->setCellValueExplicit($letter . ($i + 6), $numeric ? (float) $v : service('reports')->format($v, $format), $numeric ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
            if (in_array($format, ['money', 'decimal'], true) && $data['rows']) {
                $sheet->getStyle($letter . '6:' . $letter . (count($data['rows']) + 7))->getNumberFormat()->setFormatCode($format === 'money' ? '#,##0.00' : '0.0');
            }
        }
        $sheet->getStyle("A5:{$last}5")->applyFromArray(['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '14305A']]]);
        if (! empty($data['sums'])) {
            // After an empty line, so that sorting and filtering in Excel leave the totals alone
            $line = count($data['rows']) + 7;
            $c    = 1;
            foreach (array_keys($cols) as $key) {
                $letter = Coordinate::stringFromColumnIndex($c++);
                if (isset($data['sums'][$key])) {
                    $sheet->setCellValueExplicit($letter . $line, $data['sums'][$key], DataType::TYPE_NUMERIC);
                } elseif ($letter === 'A') {
                    $sheet->setCellValueExplicit('A' . $line, $data['truncated'] ? "Total of all {$data['total']} rows" : 'Total', DataType::TYPE_STRING);
                }
            }
            $sheet->getStyle("A{$line}:{$last}{$line}")->getFont()->setBold(true);
        }
        $sheet->freezePane('A6');
        $sheet->setAutoFilter("A5:{$last}" . max(5, count($data['rows']) + 5));

        $tmp = tempnam(WRITEPATH . 'cache', 'xls');
        (new Xlsx($book))->save($tmp);
        $body = file_get_contents($tmp);
        unlink($tmp);

        return $this->download("{$name}.xlsx", 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $body);
    }

    private function download(string $file, string $type, string $body): ResponseInterface
    {
        return service('response')->setHeader('Content-Disposition', "attachment; filename=\"{$file}\"")->setContentType($type, '')->setBody($body);
    }
}
