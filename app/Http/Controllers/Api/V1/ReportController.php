<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateReportJob;
use App\Models\Report;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function store(): JsonResponse
    {
        $report = Report::create([
            'status' => Report::STATUS_PENDING,
        ]);

        GenerateReportJob::dispatch($report->id);

        return response()->json([
            'success' => true,
            'message' => 'Report generation queued.',
            'data' => $report->fresh(),
        ], 202);
    }

    public function show(Report $report): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $report,
        ]);
    }

    public function download(Report $report): StreamedResponse|JsonResponse
    {
        if ($report->status !== Report::STATUS_COMPLETED) {
            return response()->json([
                'success' => false,
                'message' => "Report is not ready for download (current status: {$report->status}).",
            ], 409);
        }

        if ($report->file_path === null || ! Storage::disk('local')->exists($report->file_path)) {
            return response()->json([
                'success' => false,
                'message' => 'Report PDF file could not be found.',
            ], 404);
        }

        return Storage::disk('local')->download(
            $report->file_path,
            "report-{$report->id}.pdf",
            ['Content-Type' => 'application/pdf']
        );
    }
}
