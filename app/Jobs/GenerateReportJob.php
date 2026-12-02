<?php

namespace App\Jobs;

use App\Models\Report;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateReportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $reportId)
    {
    }

    public function handle(): void
    {
        $report = Report::find($this->reportId);

        if ($report === null) {
            return;
        }

        $report->update([
            'status' => Report::STATUS_PROCESSING,
            'error_message' => null,
        ]);

        try {
            // sleep(5); // Uncomment to simulate a slow 5-second PDF generation task during demo
            $filePath = "reports/report-{$report->id}.pdf";
            $pdfContent = $this->buildPdfDocument($report);

            Storage::disk('local')->put($filePath, $pdfContent);

            $report->update([
                'status' => Report::STATUS_COMPLETED,
                'file_path' => $filePath,
                'error_message' => null,
            ]);
        } catch (Throwable $exception) {
            $report->update([
                'status' => Report::STATUS_FAILED,
                'error_message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        Report::where('id', $this->reportId)->update([
            'status' => Report::STATUS_FAILED,
            'error_message' => $exception?->getMessage() ?? 'Report generation failed.',
        ]);
    }

    /**
     * Build a minimal valid PDF 1.4 document with report metadata.
     */
    private function buildPdfDocument(Report $report): string
    {
        $lines = [
            'AsyncTask PDF Report',
            'Report ID: ' . $report->id,
            'Generated At: ' . now()->toIso8601String(),
            'Status: completed',
        ];

        $textCommands = "BT\n/F1 16 Tf\n50 750 Td\n";
        foreach ($lines as $index => $line) {
            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
            if ($index > 0) {
                $textCommands .= "0 -24 Td\n";
            }
            $textCommands .= "({$escaped}) Tj\n";
        }
        $textCommands .= 'ET';

        $objects = [
            1 => "<< /Type /Catalog /Pages 2 0 R >>",
            2 => "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
            3 => "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>",
            4 => "<< /Length " . strlen($textCommands) . " >>\nstream\n{$textCommands}\nendstream",
            5 => "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";

        foreach ($objects as $number => $unused) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$number]);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }
}
