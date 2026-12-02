<?php

namespace Tests\Feature;

use App\Jobs\GenerateReportJob;
use App\Models\Report;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_post_reports_creates_pending_report_and_dispatches_job(): void
    {
        Queue::fake();

        $response = $this->postJson('/api/v1/reports');

        $response->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', Report::STATUS_PENDING);

        $reportId = $response->json('data.id');

        $this->assertDatabaseHas('reports', [
            'id' => $reportId,
            'status' => Report::STATUS_PENDING,
        ]);

        Queue::assertPushed(GenerateReportJob::class, function (GenerateReportJob $job) use ($reportId): bool {
            return $job->reportId === $reportId;
        });
    }

    public function test_generate_report_job_creates_pdf_and_marks_report_completed(): void
    {
        Storage::fake('local');

        $report = Report::create(['status' => Report::STATUS_PENDING]);

        (new GenerateReportJob($report->id))->handle();

        $report->refresh();

        $this->assertSame(Report::STATUS_COMPLETED, $report->status);
        $this->assertSame("reports/report-{$report->id}.pdf", $report->file_path);
        $this->assertNull($report->error_message);

        Storage::disk('local')->assertExists($report->file_path);
        $this->assertStringStartsWith('%PDF-1.4', Storage::disk('local')->get($report->file_path));
    }

    public function test_get_report_returns_current_status(): void
    {
        $report = Report::create(['status' => Report::STATUS_PROCESSING]);

        $this->getJson("/api/v1/reports/{$report->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $report->id)
            ->assertJsonPath('data.status', Report::STATUS_PROCESSING);
    }

    public function test_download_returns_conflict_when_not_completed_and_pdf_when_completed(): void
    {
        Storage::fake('local');

        $pending = Report::create(['status' => Report::STATUS_PENDING]);

        $this->getJson("/api/v1/reports/{$pending->id}/download")
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        (new GenerateReportJob($pending->id))->handle();

        $response = $this->get("/api/v1/reports/{$pending->id}/download");

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
    }
}
