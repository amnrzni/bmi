<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BowlingProofController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\ConsentController;
use App\Livewire\Analytics;
use App\Livewire\Events;
use App\Livewire\Home;
use App\Livewire\Merdeka\Judging;
use App\Livewire\Merdeka\Login as MerdekaLogin;
use App\Livewire\Merdeka\Results;
use App\Livewire\MyProgress;
use App\Livewire\Roster;
use App\Livewire\RosterImport;
use App\Livewire\Tournaments\Bowling as TournamentBowling;
use App\Livewire\Tournaments\Index as TournamentIndex;
use App\Livewire\Tournaments\Setup as TournamentSetup;
use App\Livewire\Tournaments\Show as TournamentShow;
use App\Livewire\WeighInSession;
use Illuminate\Support\Facades\Route;

// ------------------------------------------------------------------ guest

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);

    Route::get('/auth/sso/redirect', [SsoController::class, 'redirect'])->name('sso.redirect');
    Route::get('/auth/sso/callback', [SsoController::class, 'callback'])->name('sso.callback');
    Route::get('/auth/sso/stub', [SsoController::class, 'stub'])->name('sso.stub');
});

Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
Route::get('/logout', [LoginController::class, 'destroy']);

// ------------------------------------------------------- authenticated

Route::middleware('auth')->group(function () {
    // The consent gate itself must sit outside the `consented` middleware,
    // or it would redirect to itself.
    Route::get('/consent', [ConsentController::class, 'show'])->name('consent.show');
    Route::post('/consent', [ConsentController::class, 'store'])->name('consent.store');
    Route::post('/withdraw', [ConsentController::class, 'withdraw'])->name('consent.withdraw');

    // Bowling proof photos. Outside `consented`: a captain is there to key in a
    // team's scores, not to join the challenge. The controller checks the team.
    Route::get('/tournaments/proofs/{proof}', BowlingProofController::class)->name('tournaments.proof');

    Route::middleware('consented')->group(function () {
        Route::get('/', Home::class)->name('home');
        Route::get('/me', MyProgress::class)->name('me');

        // Everyone sees events; the admin controls are guarded inside the
        // component rather than by route middleware, since staff use this page
        // too for RSVP and check-in.
        Route::get('/events', Events::class)->name('events');

        // Roster, batch entry and full analytics are admin-only.
        Route::middleware('admin')->group(function () {
            // The contest's admin side. Its judging side is not here at all —
            // see the guest block below.
            Route::get('/merdeka/keputusan', Results::class)->name('merdeka.results');

            Route::get('/weigh-in', WeighInSession::class)->name('weigh-in');
            Route::get('/roster', Roster::class)->name('roster');
            Route::get('/roster/import', RosterImport::class)->name('roster.import');
            Route::get('/analytics', Analytics::class)->name('analytics');

            Route::get('/tournaments/{tournament}/setup', TournamentSetup::class)->name('tournaments.setup');
        });
    });
});

// ------------------------------------------------------------ tournaments

/*
 | Watching needs no sign-in: players, family and anyone else at the venue
 | follow the scores from a shared link. Admin controls live on the same page
 | and are gated inside the component, like events; setup is above, behind
 | the admin middleware.
 */
Route::get('/tournaments', TournamentIndex::class)->name('tournaments.index');
Route::get('/tournaments/{tournament}', TournamentShow::class)->name('tournaments.show');
Route::get('/tournaments/{tournament}/bowling', TournamentBowling::class)->name('tournaments.bowling');

// ------------------------------------------------- Merdeka corner contest

/*
 | Outside app auth entirely. The panel is a handful of people judging office
 | decorations once, and putting them through QCXIS — roster rows, consent,
 | sessions — was more apparatus than the contest is worth. A listed email is
 | the whole door; `merdeka.judge` is what holds it.
 |
 | Unlisted in the nav, reached by direct link.
 */
Route::prefix('merdeka')->group(function () {
    Route::get('/masuk', MerdekaLogin::class)->name('merdeka.login');

    Route::middleware('merdeka.judge')->group(function () {
        Route::get('/', Judging::class)->name('merdeka.judging');
    });
});
