<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Reporting\Models\ReportExport;
use App\Support\Tenancy\TenantPaths;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class LocalReportExportService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Generate a real local CSV, XLSX (OOXML Zip), or PDF 1.4 export stored strictly under the tenant directory.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, scalar|null>>  $rows
     */
    public function generate(
        int $organizationId,
        int $userId,
        string $reportType,
        string $format,
        string $title,
        array $headers,
        array $rows,
        array $filters = [],
    ): ReportExport {
        $dir = TenantPaths::storageDirectory($organizationId, 'reports');
        $filename = $reportType.'_'.now()->format('YmdHis').'_'.Str::random(6).'.'.$format;
        $relativePath = "{$dir}/{$filename}";

        Storage::disk('local')->makeDirectory($dir);
        $absPath = Storage::disk('local')->path($relativePath);

        match ($format) {
            'csv' => $this->writeCsv($absPath, $headers, $rows),
            'xlsx' => $this->writeXlsx($absPath, $title, $headers, $rows),
            'pdf' => $this->writePdf($absPath, $title, $headers, $rows),
        };

        $export = ReportExport::query()->create([
            'organization_id' => $organizationId,
            'requested_by_user_id' => $userId,
            'report_type' => $reportType,
            'format' => $format,
            'filters_json' => $filters,
            'status' => 'completed',
            'storage_path' => $relativePath,
            'expires_at' => now()->addDays(7),
        ]);

        $this->auditLogger->record('report.exported', 'report_export', $export->id, null, [
            'report_type' => $reportType,
            'format' => $format,
        ], $organizationId, $userId);

        return $export;
    }

    private function writeCsv(string $path, array $headers, array $rows): void
    {
        $fp = fopen($path, 'wb');
        fwrite($fp, "\xEF\xBB\xBF"); // UTF-8 BOM for Arabic Excel compatibility
        fputcsv($fp, $headers);
        foreach ($rows as $row) {
            fputcsv($fp, array_map(fn ($v) => (string) ($v ?? ''), $row));
        }
        fclose($fp);
    }

    private function writeXlsx(string $path, string $sheetTitle, array $headers, array $rows): void
    {
        $allRows = array_merge([$headers], $rows);
        $rowsXml = '';
        foreach ($allRows as $rIdx => $row) {
            $rowNum = $rIdx + 1;
            $rowsXml .= "<row r=\"{$rowNum}\">";
            foreach (array_values($row) as $cIdx => $val) {
                $col = $this->colLetter($cIdx);
                $escaped = htmlspecialchars((string) ($val ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $rowsXml .= "<c r=\"{$col}{$rowNum}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>";
            }
            $rowsXml .= '</row>';
        }

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $safeTitle = htmlspecialchars(mb_substr($sheetTitle, 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $zip->addFromString('xl/workbook.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\"?><workbook xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\" xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><sheets><sheet name=\"{$safeTitle}\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\"?><worksheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\"><sheetData>{$rowsXml}</sheetData></worksheet>");
        $zip->close();
    }

    private function writePdf(string $path, string $title, array $headers, array $rows): void
    {
        $lines = [$title, str_repeat('-', 40), implode(' | ', $headers)];
        foreach (array_slice($rows, 0, 40) as $row) {
            $lines[] = implode(' | ', array_map(fn ($v) => preg_replace('/[^\x20-\x7E]/', '?', (string) ($v ?? '')), $row));
        }

        $streamLines = ["BT\n/F1 10 Tf\n40 760 Td\n14 TL"];
        foreach ($lines as $line) {
            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
            $streamLines[] = "({$escaped}) Tj T*";
        }
        $streamLines[] = 'ET';
        $stream = implode("\n", $streamLines);

        $objects = [
            "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n",
            "2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n",
            "3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >> endobj\n",
            '4 0 obj << /Length '.strlen($stream)." >> stream\n{$stream}\nendstream endobj\n",
            "5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= 'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";
        file_put_contents($path, $pdf);
    }

    private function colLetter(int $index): string
    {
        $letter = '';
        $n = $index;
        while ($n >= 0) {
            $letter = chr(65 + ($n % 26)).$letter;
            $n = intdiv($n, 26) - 1;
        }

        return $letter;
    }
}
