<?php

use App\Http\Controllers\Admin\AdminAccessController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\CandidatesController as AdminCandidatesController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ElectionSettingsController as AdminElectionSettingsController;
use App\Http\Controllers\Admin\MembersController as AdminMembersController;
use App\Http\Controllers\Admin\PositionsController as AdminPositionsController;
use App\Http\Controllers\Admin\ResultsController as AdminResultsController;
use App\Http\Controllers\Admin\SettingsAuditController as AdminSettingsAuditController;
use App\Http\Controllers\Admin\SuperAdminOverviewController as AdminSuperAdminOverviewController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ResultsController;
use App\Http\Controllers\SubmitBallotController;
use App\Models\Election;
use App\Services\BallotDefinitionService;
use App\Services\BallotStyleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/', fn (): RedirectResponse => redirect()->route('admin.login'))->name('home');
    Route::get('/login', [AdminAuthController::class, 'create'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware(['throttle:10,1,admin-login', 'admin.audit'])->name('login.submit');
    Route::post('/logout', [AdminAuthController::class, 'logout'])->middleware(['admin.auth', 'admin.audit'])->name('logout');

    Route::middleware(['admin.auth', 'admin.audit'])->group(function () {
        Route::get('/password/change', [AdminAuthController::class, 'passwordEdit'])->name('password.edit');
        Route::post('/password/change', [AdminAuthController::class, 'passwordUpdate'])->name('password.update');
        Route::get('/mfa/enroll', [AdminAuthController::class, 'mfaEnroll'])->middleware('throttle:6,10,admin-mfa-delivery')->name('mfa.enroll');
        Route::post('/mfa/confirm', [AdminAuthController::class, 'mfaConfirm'])->middleware('throttle:5,1,admin-mfa-verify')->name('mfa.confirm');
        Route::get('/mfa/challenge', [AdminAuthController::class, 'mfaChallenge'])->middleware('throttle:6,10,admin-mfa-delivery')->name('mfa.challenge');
        Route::post('/mfa/verify', [AdminAuthController::class, 'mfaVerify'])->middleware('throttle:5,1,admin-mfa-verify')->name('mfa.verify');

        Route::get('/overview', [AdminDashboardController::class, 'overview'])->name('overview');
        Route::get('/members', [AdminMembersController::class, 'index'])->name('members');
        Route::post('/members', [AdminMembersController::class, 'store'])->name('members.store');
        Route::post('/members/import/preview', [AdminMembersController::class, 'previewImport'])->name('members.import.preview');
        Route::post('/members/import/confirm', [AdminMembersController::class, 'confirmImport'])->name('members.import.confirm');
        Route::post('/members/import/cancel', [AdminMembersController::class, 'cancelImport'])->name('members.import.cancel');
        Route::get('/members/export', [AdminMembersController::class, 'downloadList'])->name('members.export');
        Route::post('/members/eligibility', [AdminMembersController::class, 'setEligibility'])->name('members.eligibility');
        Route::patch('/members/{user}', [AdminMembersController::class, 'update'])->name('members.update');
        Route::delete('/members/{user}', [AdminMembersController::class, 'destroy'])->name('members.destroy');
        Route::get('/positions', fn () => app(AdminDashboardController::class)->page('positions'))->name('positions');
        Route::patch('/positions/{position}/inclusion', [AdminPositionsController::class, 'updateInclusion'])->name('positions.inclusion');
        Route::patch('/positions/{position}/scope', [AdminPositionsController::class, 'updateScope'])->name('positions.scope');
        Route::get('/candidates', [AdminCandidatesController::class, 'index'])->name('candidates');
        Route::post('/candidates', [AdminCandidatesController::class, 'store'])->name('candidates.store');
        Route::delete('/candidates/{candidate}', [AdminCandidatesController::class, 'destroy'])->name('candidates.destroy');
        Route::patch('/candidates/{candidate}', [AdminCandidatesController::class, 'update'])->name('candidates.update');
        Route::post('/candidates/approve-selected', [AdminCandidatesController::class, 'approveSelected'])->name('candidates.approve-selected');
        Route::post('/candidates/unapprove-selected', [AdminCandidatesController::class, 'unapproveSelected'])->name('candidates.unapprove-selected');
        Route::patch('/candidates/{candidate}/approve', [AdminCandidatesController::class, 'approve'])->name('candidates.approve');
        Route::patch('/candidates/{candidate}/unapprove', [AdminCandidatesController::class, 'unapprove'])->name('candidates.unapprove');
        Route::get('/election-settings', [AdminElectionSettingsController::class, 'show'])->name('election-settings');
        Route::patch('/election-settings', [AdminElectionSettingsController::class, 'saveDraft'])->name('election-settings.update');
        Route::post('/election-settings/schedule', [AdminElectionSettingsController::class, 'schedule'])->name('election-settings.schedule');
        Route::post('/election-settings/reset', [AdminElectionSettingsController::class, 'resetSchedule'])->name('election-settings.reset');
        Route::get('/participation', [AdminDashboardController::class, 'participation'])->name('participation');
        Route::get('/results', [AdminResultsController::class, 'index'])->name('results');
        Route::get('/results/report.pdf', [AdminResultsController::class, 'pdf'])
            ->middleware(['throttle:20,1,admin-reports', 'cache.headers:private;no_store;no_cache;must_revalidate'])
            ->name('results.report.pdf');
        Route::get('/results/report.xlsx', [AdminResultsController::class, 'excel'])
            ->middleware(['throttle:20,1,admin-reports', 'cache.headers:private;no_store;no_cache;must_revalidate'])
            ->name('results.report.excel');
        // Route::get('/voter-support', fn () => app(AdminDashboardController::class)->page('voter-support'))->name('voter-support');
        Route::get('/admin-access', fn () => app(AdminDashboardController::class)->page('admin-access'))->name('admin-access');
        Route::get('/settings-audit', fn () => app(AdminDashboardController::class)->page('settings-audit'))->name('settings-audit');
        Route::post('/admin-access', [AdminAccessController::class, 'store'])->name('admin-access.store');
        Route::patch('/admin-access/{administrator}', [AdminAccessController::class, 'update'])->name('admin-access.update');
        Route::patch('/admin-access/{administrator}/status', [AdminAccessController::class, 'updateStatus'])->name('admin-access.status');
        Route::delete('/admin-access/{administrator}', [AdminAccessController::class, 'destroy'])->name('admin-access.destroy');
        Route::patch('/settings-audit/refresh-interval', [AdminSettingsAuditController::class, 'updateRefreshInterval'])->name('settings-audit.refresh-interval');
        Route::get('/super-admin/live-standings', [AdminSuperAdminOverviewController::class, 'liveStandings'])
            ->middleware(['throttle:live-standings', 'cache.headers:private;no_store;no_cache;must_revalidate'])
            ->name('super-admin.live-standings');
    });
});

$ballotForVoter = static function (Request $request): array {
    $election = Election::query()->where('year', 2026)->first();
    if (! $election) {
        return ['version' => '', 'approvalRule' => null, 'positions' => []];
    }

    $definitions = app(BallotDefinitionService::class);
    $styles = app(BallotStyleService::class);
    $definition = $election->isAcceptingBallots()
        ? $definitions->freezeForVoting($election)
        : $definitions->forElection($election);

    $allowedScopes = $styles->allowedScopes($styles->styleForUser($request->user()));

    return $definitions->presentForVoter($definition, $allowedScopes);
};

$redirectCompletedVoter = static function (Request $request): ?RedirectResponse {
    $election = Election::query()->where('year', 2026)->first();
    if (! $election) {
        return null;
    }

    if ($election->closes_at !== null && ! $election->closes_at->isFuture()) {
        return redirect()->route('results.index');
    }

    if ($request->user()->hasSubmittedBallotFor($election)) {
        return redirect()->route('results.status');
    }

    return null;
};

Route::get('/', function (Request $request) {
    return Inertia::render('auth/SignIn', [
        'welcomeNotice' => $request->session()->get('welcome_notice'),
        'setupNotice' => $request->session()->get('setup_notice'),
    ]);
});

Route::post('/account/start', [PasswordResetController::class, 'beginSignIn'])
    ->middleware(['throttle:voter-sign-in', 'election.window', 'user.audit'])
    ->name('account.start');
Route::get('/login', [AuthController::class, 'create'])->middleware('election.window')->name('login');
Route::post('/login', [AuthController::class, 'login'])
    ->middleware(['throttle:voter-sign-in', 'election.window', 'user.audit'])
    ->name('login.submit');
Route::get('/login/verify-code', [AuthController::class, 'showLoginCode'])->middleware('election.window')->name('login.code');
Route::post('/login/verify-code', [AuthController::class, 'verifyLoginCode'])
    ->middleware(['throttle:voter-login-code', 'election.window', 'user.audit'])
    ->name('login.code.verify');
Route::post('/logout', [AuthController::class, 'logout'])->middleware(['auth', 'user.audit'])->name('logout');
Route::get('/recover', [PasswordResetController::class, 'createRequest'])
    ->middleware(['election.window', 'cache.headers:private;no_store;no_cache;must_revalidate'])
    ->name('password.request');
Route::post('/recover', [PasswordResetController::class, 'sendLink'])
    ->middleware(['throttle:10,1,password-email', 'election.window', 'user.audit'])
    ->name('password.email');
Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])
    ->middleware(['election.window', 'cache.headers:private;no_store;no_cache;must_revalidate'])
    ->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'update'])
    ->middleware(['throttle:10,1,password-update', 'election.window', 'user.audit'])
    ->name('password.update');
Route::post('/password/setup', [AuthController::class, 'setupPassword'])
    ->middleware(['election.window', 'auth', 'user.audit'])
    ->name('password.setup');
Route::post('/ballot', SubmitBallotController::class)
    ->middleware(['election.window', 'auth', 'user.audit'])
    ->name('ballot.submit');
Route::get('/setup-password', function (Request $request) use ($redirectCompletedVoter) {
    if ($redirect = $redirectCompletedVoter($request)) {
        return $redirect;
    }

    if (! $request->user()->must_change_password) {
        return redirect($request->session()->get('election_rules_acknowledged') === true ? '/ballot' : '/election-rules');
    }

    return Inertia::render('auth/PasswordSetup');
})->middleware(['election.window', 'auth', 'cache.headers:private;no_store;no_cache;must_revalidate']);
Route::get('/password-updated', fn () => Inertia::render('auth/PasswordUpdated'));
Route::get('/election-rules', function (Request $request) use ($redirectCompletedVoter) {
    if ($redirect = $redirectCompletedVoter($request)) {
        return $redirect;
    }

    if ($request->user()->must_change_password) {
        return redirect('/setup-password');
    }

    if ($request->session()->get('election_rules_acknowledged') === true) {
        return redirect('/ballot');
    }

    return Inertia::render('election/ElectionRules');
})->middleware(['election.window', 'auth', 'cache.headers:private;no_store;no_cache;must_revalidate']);
Route::post('/election-rules/accept', function (Request $request) use ($redirectCompletedVoter) {
    if ($redirect = $redirectCompletedVoter($request)) {
        return $redirect;
    }

    if ($request->user()->must_change_password) {
        return redirect('/setup-password');
    }

    $request->session()->put('election_rules_acknowledged', true);

    return redirect('/ballot');
})->middleware(['election.window', 'auth', 'user.audit', 'cache.headers:private;no_store;no_cache;must_revalidate'])
    ->name('election-rules.accept');
Route::get('/ballot', function (Request $request) use ($ballotForVoter, $redirectCompletedVoter) {
    if ($redirect = $redirectCompletedVoter($request)) {
        return $redirect;
    }

    if ($request->user()->must_change_password) {
        return redirect('/setup-password');
    }

    if ($request->session()->get('election_rules_acknowledged') !== true) {
        return redirect('/election-rules');
    }

    return Inertia::render('election/Ballot', ['ballot' => $ballotForVoter($request)]);
})->middleware(['election.window', 'auth', 'cache.headers:private;no_store;no_cache;must_revalidate']);
Route::get('/review', function (Request $request) use ($ballotForVoter, $redirectCompletedVoter) {
    if ($redirect = $redirectCompletedVoter($request)) {
        return $redirect;
    }

    if ($request->user()->must_change_password) {
        return redirect('/setup-password');
    }

    if ($request->session()->get('election_rules_acknowledged') !== true) {
        return redirect('/election-rules');
    }

    return Inertia::render('election/Review', ['ballot' => $ballotForVoter($request)]);
})->middleware(['election.window', 'auth', 'cache.headers:private;no_store;no_cache;must_revalidate']);
Route::get('/success', function (Request $request) {
    $election = Election::query()->where('year', 2026)->first();
    if ($election && $election->closes_at !== null && ! $election->closes_at->isFuture()) {
        return redirect()->route('results.index');
    }

    if ($election && $request->user()->hasSubmittedBallotFor($election)) {
        $successUserId = $request->session()->pull('ballot_success_user_id');
        if ((string) $successUserId === (string) $request->user()->getKey()) {
            return Inertia::render('election/Success');
        }

        return redirect()->route('results.status');
    }

    if ($request->user()->must_change_password) {
        return redirect('/setup-password');
    }

    return redirect($request->session()->get('election_rules_acknowledged') === true ? '/ballot' : '/election-rules');
})->middleware(['election.window', 'auth', 'cache.headers:private;no_store;no_cache;must_revalidate'])->name('ballot.success');
Route::get('/results/status', function () {
    $election = Election::where('year', 2026)->firstOrFail();
    if ($election->closes_at !== null && ! $election->closes_at->isFuture()) {
        return redirect()->route('results.index');
    }

    return Inertia::render('election/ResultsStatus', [
        'serverNow' => now()->toIso8601String(),
        'closesAt' => $election->closes_at?->toIso8601String(),
        'opensAt' => $election->opens_at?->toIso8601String(),
        'timezone' => $election->timezone,
        'status' => $election->pollStatus(),
        'showCountdown' => $election->show_countdown,
    ]);
})->middleware(['election.window', 'auth', 'cache.headers:private;no_store;no_cache;must_revalidate'])->name('results.status');
Route::get('/results', ResultsController::class)
    ->middleware(['election.window', 'auth', 'cache.headers:private;no_store;no_cache;must_revalidate'])
    ->name('results.index');
