<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Election;
use App\Services\ElectionReportService;
use App\Support\ElectionResults;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ResultsController extends Controller
{
    public function index(ElectionResults $results): Response
    {
        $election = Election::query()->where('year', 2026)->first();
        $resultsReady = $election !== null && $election->resultsArePublished();
        $resultsData = $resultsReady ? $results->published($election) : null;

        return Inertia::render('admin/Section', [
            'section' => 'results',
            'title' => 'Results & reports',
            'admin' => Auth::guard('admin')->user(),
            'rows' => [],
            'resultsReady' => $resultsReady,
            'resultsData' => $resultsData,
            'reportsAvailable' => $resultsData !== null && $resultsData['integrity']['passed'],
            'election' => $election ? [
                'title' => $election->title,
                'lifecycle' => $election->lifecycle,
                'status' => $election->pollStatus(),
                'opensAt' => $election->opens_at?->toIso8601String(),
                'closesAt' => $election->closes_at?->toIso8601String(),
                'timezone' => $election->timezone,
                'publishedAt' => $resultsData['publishedAt'] ?? null,
                'suspended' => (bool) $election->suspended,
            ] : null,
        ]);
    }

    public function pdf(ElectionResults $results, ElectionReportService $reports): HttpResponse
    {
        $published = $this->publishedResults($results);

        return response($reports->pdf($published, CarbonImmutable::now()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$reports->filename($published, 'pdf').'"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
        ]);
    }

    public function excel(ElectionResults $results, ElectionReportService $reports): HttpResponse
    {
        $published = $this->publishedResults($results);

        return response($reports->xlsx($published), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$reports->filename($published, 'xlsx').'"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Reports exist only for published results that passed reconciliation.
     *
     * @return array<string, mixed>
     */
    private function publishedResults(ElectionResults $results): array
    {
        $election = Election::query()->where('year', 2026)->first();
        abort_unless($election !== null && $election->resultsArePublished(), 403, 'Reports are available after the poll closes and results are published.');

        $published = $results->published($election);
        abort_unless($published['integrity']['passed'], 409, 'Results are withheld until the integrity check passes.');

        return $published;
    }
}
