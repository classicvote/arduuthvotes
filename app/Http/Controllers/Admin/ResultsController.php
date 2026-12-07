<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Election;
use App\Support\ElectionResults;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ResultsController extends Controller
{
    public function index(ElectionResults $results): Response
    {
        $election = Election::query()->where('year', 2026)->first();
        $resultsReady = $election !== null
            && $election->closes_at !== null
            && ! $election->closes_at->isFuture();

        return Inertia::render('admin/Section', [
            'section' => 'results',
            'title' => 'Results & reports',
            'admin' => Auth::guard('admin')->user(),
            'rows' => [],
            'resultsReady' => $resultsReady,
            'resultsData' => $resultsReady ? $results->summarize($election) : null,
            'election' => $election ? [
                'title' => $election->title,
                'lifecycle' => $election->lifecycle,
                'status' => $election->pollStatus(),
                'opensAt' => $election->opens_at?->toIso8601String(),
                'closesAt' => $election->closes_at?->toIso8601String(),
                'timezone' => $election->timezone,
                'publishedAt' => $resultsReady ? $election->closes_at?->toIso8601String() : null,
                'suspended' => (bool) $election->suspended,
            ] : null,
        ]);
    }
}
