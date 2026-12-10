<?php

namespace App\Http\Controllers;

use App\Models\Election;
use App\Support\ElectionResults;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ResultsController extends Controller
{
    public function __invoke(ElectionResults $results): Response|RedirectResponse
    {
        $election = Election::query()->where('year', 2026)->first();
        if ($election && ! $election->resultsArePublished()) {
            return redirect()->route('results.status');
        }

        return Inertia::render('election/Results', [
            'results' => $election ? $results->published($election) : $results->summarize(null),
        ]);
    }
}
