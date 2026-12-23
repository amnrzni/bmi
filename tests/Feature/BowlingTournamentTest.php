<?php

use App\Enums\Division;
use App\Livewire\Tournaments\Bowling;
use App\Livewire\Tournaments\Index;
use App\Livewire\Tournaments\Setup;
use App\Models\Tournament;
use App\Models\TournamentBowlingProof;
use App\Models\TournamentPlayer;
use App\Models\User;
use App\Services\BowlingRecorder;
use App\Support\BowlingBoard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->tournament = Tournament::create(['name' => 'Bowl Night', 'slug' => 'bowl-night', 'format' => 'bowling', 'bowling_game2_open' => true]);
    $this->teamA = $this->tournament->teams()->create(['name' => 'Team A', 'lane' => '1 & 2', 'sort_order' => 1]);
    $this->teamB = $this->tournament->teams()->create(['name' => 'Team B', 'lane' => '3 & 4', 'sort_order' => 2]);

    $this->place = function ($team, ?User $user = null, array $extra = []) {
        return $this->tournament->players()->create([
            'tournament_team_id' => $team->id,
            'user_id' => $user?->id,
            'guest_name' => $user ? null : ($extra['guest_name'] ?? 'Guesty'),
            'division' => $extra['division'] ?? Division::Men,
            'is_captain' => $extra['is_captain'] ?? false,
            'is_out' => $extra['is_out'] ?? false,
        ]);
    };

    $this->captainA = User::factory()->create(['name' => 'Captain Alpha']);
    $this->captainB = User::factory()->create(['name' => 'Captain Bravo']);
    $this->memberA = User::factory()->create(['name' => 'Member Alpha']);

    $this->capA = ($this->place)($this->teamA, $this->captainA, ['is_captain' => true]);
    $this->capB = ($this->place)($this->teamB, $this->captainB, ['is_captain' => true]);
    $this->bowlerA = ($this->place)($this->teamA, $this->memberA, ['division' => Division::Women]);
    $this->guestA = ($this->place)($this->teamA, null, ['guest_name' => 'Kak Long']);

    $this->page = fn (?User $as = null, array $params = []) => ($as ? Livewire::actingAs($as) : Livewire::withoutLazyLoading())
        ->withQueryParams(['team' => $this->teamA->id, ...$params])
        ->test(Bowling::class, ['tournament' => $this->tournament]);
});

// ------------------------------------------------------------------ who may score

it('lets a captain score their own team, guests included', function () {
    ($this->page)($this->captainA)
        ->set("scores.{$this->bowlerA->id}.1", '187')
        ->set("scores.{$this->guestA->id}.2", '95')
        ->assertHasNoErrors();

    expect($this->bowlerA->bowlingGames()->sole()->score)->toBe(187)
        ->and($this->guestA->bowlingGames()->sole()->only('game', 'score'))->toBe(['game' => 2, 'score' => 95]);
});

it('refuses anyone but that captain or an admin', function (string $who) {
    $user = $who === 'other captain' ? $this->captainB : $this->memberA;

    ($this->page)($user)->set("scores.{$this->bowlerA->id}.1", '150')->assertForbidden();

    expect($this->bowlerA->bowlingGames()->count())->toBe(0);
})->with(['other captain', 'team member']);

it('refuses a viewer who is not signed in', function () {
    Livewire::withQueryParams(['team' => $this->teamA->id])
        ->test(Bowling::class, ['tournament' => $this->tournament])
        ->set("scores.{$this->bowlerA->id}.1", '150')
        ->assertForbidden();

    expect($this->bowlerA->bowlingGames()->count())->toBe(0);
});

it('lets an admin correct any team', function () {
    ($this->page)($this->admin, ['team' => $this->teamB->id])
        ->set("scores.{$this->capB->id}.1", '210')
        ->assertHasNoErrors();

    expect($this->capB->bowlingGames()->sole()->score)->toBe(210);
});

it('checks the gate against the team, not against what is on screen', function () {
    // Captain A has Team A open but posts a Team B player's box.
    ($this->page)($this->captainA)->set("scores.{$this->capB->id}.1", '150')->assertForbidden();
});

it('rejects impossible scores and clears a box left blank', function () {
    $page = ($this->page)($this->captainA);

    $page->set("scores.{$this->bowlerA->id}.1", '301')->assertHasErrors("scores.{$this->bowlerA->id}.1");
    $page->set("scores.{$this->bowlerA->id}.1", 'abc')->assertHasErrors("scores.{$this->bowlerA->id}.1");
    $page->set("scores.{$this->bowlerA->id}.1", '-5')->assertHasErrors("scores.{$this->bowlerA->id}.1");
    expect($this->bowlerA->bowlingGames()->count())->toBe(0);

    $page->set("scores.{$this->bowlerA->id}.1", '300')->assertHasNoErrors();
    expect($this->bowlerA->bowlingGames()->sole()->score)->toBe(300);

    $page->set("scores.{$this->bowlerA->id}.1", '')->assertHasNoErrors();
    expect($this->bowlerA->bowlingGames()->count())->toBe(0);
});

it('shows inputs only to people who may score', function () {
    $box = 'wire:model.live.blur="scores.'.$this->bowlerA->id.'.1"';

    // Signed out first: Livewire::actingAs below stays signed in for the test.
    $this->get(route('tournaments.bowling', ['tournament' => $this->tournament, 'team' => $this->teamA->id]))
        ->assertOk()
        ->assertDontSee($box, false)
        ->assertSee('Sign in');

    ($this->page)($this->captainA)->assertSeeHtml($box);
    ($this->page)($this->memberA)->assertDontSeeHtml($box)->assertSee('captain');
});

it('saves a score as soon as the box is left, not with the next click', function () {
    // Livewire 4's plain .blur only updates the browser's copy; .live sends it.
    ($this->page)($this->captainA)->assertSeeHtml('wire:model.live.blur="scores.'.$this->bowlerA->id.'.1"');
});

// ------------------------------------------------------------------ game locks

it('starts a new tournament with game 2 locked', function () {
    $fresh = Tournament::create(['name' => 'New', 'slug' => 'new', 'format' => 'bowling'])->fresh();

    expect($fresh->bowlingGameOpen(1))->toBeTrue()->and($fresh->bowlingGameOpen(2))->toBeFalse();
});

it('keeps captains out of a locked game but lets admins correct it', function () {
    $this->tournament->update(['bowling_game2_open' => false]);

    ($this->page)($this->captainA)
        ->assertSee('Game 2 is locked')
        ->assertDontSeeHtml('wire:model.live.blur="scores.'.$this->bowlerA->id.'.2"')
        ->set("scores.{$this->bowlerA->id}.2", '150')
        ->assertHasErrors("scores.{$this->bowlerA->id}.2")
        ->assertSet("scores.{$this->bowlerA->id}.2", '')
        ->set("scores.{$this->bowlerA->id}.1", '140')
        ->assertHasNoErrors("scores.{$this->bowlerA->id}.1");

    expect($this->bowlerA->bowlingGames()->pluck('score', 'game')->all())->toBe([1 => 140]);

    ($this->page)($this->admin)->set("scores.{$this->bowlerA->id}.2", '150')->assertHasNoErrors();
    expect($this->bowlerA->bowlingGames()->where('game', 2)->value('score'))->toBe(150);
});

it('lets only admins open and lock games', function () {
    $this->tournament->update(['bowling_game2_open' => false]);

    ($this->page)($this->captainA)->call('toggleGame', 2)->assertForbidden();
    expect($this->tournament->fresh()->bowlingGameOpen(2))->toBeFalse();

    ($this->page)($this->admin)->call('toggleGame', 2)->assertSee('Game 2 is now open');
    expect($this->tournament->fresh()->bowlingGameOpen(2))->toBeTrue();

    ($this->page)($this->admin)->call('toggleGame', 1);
    expect($this->tournament->fresh()->bowlingGameOpen(1))->toBeFalse();
});

// ------------------------------------------------------------------ the board

it('totals, ranks and finds the leaders', function () {
    $recorder = app(BowlingRecorder::class);
    $recorder->record($this->capA, 1, 150, $this->admin);
    $recorder->record($this->capA, 2, 160, $this->admin);
    $recorder->record($this->bowlerA, 1, 120, $this->admin);
    $recorder->record($this->capB, 1, 200, $this->admin);

    $board = BowlingBoard::for($this->tournament->fresh());

    $a = $board->teamLine($board->team($this->teamA->id));
    expect($a['g1'])->toBe(270)->and($a['g2'])->toBe(160)->and($a['total'])->toBe(430)
        ->and($a['bowlers'])->toBe(3)->and($a['done'])->toBe(1);

    expect(collect($board->teamRanking('total'))->map(fn ($l) => $l['team']->name)->all())->toBe(['Team A', 'Team B'])
        ->and(collect($board->teamRanking('average'))->map(fn ($l) => $l['team']->name)->all())->toBe(['Team B', 'Team A']);

    $men = $board->individuals(Division::Men);
    expect($men[0]['player']->id)->toBe($this->capA->id)->and($men[0]['total'])->toBe(310);
    expect($board->individuals(Division::Women)[0]['total'])->toBe(120);

    // Game 1 is still open (the guest and others haven't bowled): Team A leads it.
    $live = $board->live();
    expect($live['game'])->toBe(1)->and($live['team']->id)->toBe($this->teamA->id)->and($live['points'])->toBe(270);
});

it('leaves bowlers marked out off the board', function () {
    $this->guestA->update(['is_out' => true]);
    app(BowlingRecorder::class)->record($this->guestA, 1, 250, $this->admin);

    $board = BowlingBoard::for($this->tournament->fresh());

    expect($board->teamLine($board->team($this->teamA->id))['total'])->toBe(0);
});

it('renders every tab for viewers and admins', function () {
    app(BowlingRecorder::class)->record($this->capA, 1, 150, $this->admin);

    foreach (['programme', 'roster', 'matches', 'standings'] as $tab) {
        $this->get(route('tournaments.bowling', ['tournament' => $this->tournament, 'tab' => $tab]))->assertOk();
    }

    $this->get(route('tournaments.bowling', ['tournament' => $this->tournament, 'tab' => 'roster']))->assertSee('Kak Long');
    $this->get(route('tournaments.bowling', ['tournament' => $this->tournament, 'tab' => 'standings']))->assertSee('Team A');

    $this->actingAs($this->admin);
    foreach (['programme', 'roster', 'matches', 'standings'] as $tab) {
        $this->get(route('tournaments.bowling', ['tournament' => $this->tournament, 'tab' => $tab, 'team' => $this->teamA->id]))->assertOk();
    }
});

it('sends the ordinary tournament link to the bowling page', function () {
    $this->get(route('tournaments.show', $this->tournament))->assertRedirect(route('tournaments.bowling', $this->tournament));
});

it('does not serve the bowling page for a group tournament', function () {
    $group = tournamentWith(['X', 'Y']);

    $this->get(route('tournaments.bowling', $group))->assertNotFound();
});

it('names guests by the name they were given', function () {
    expect($this->guestA->displayName())->toBe('Kak Long')
        ->and($this->guestA->isGuest())->toBeTrue()
        ->and($this->capA->load('user')->displayName())->toBe('Captain Alpha');
});

it('will not make a guest captain', function () {
    Livewire::actingAs($this->admin)
        ->test(Bowling::class, ['tournament' => $this->tournament])
        ->call('toggleCaptain', $this->guestA->id);

    expect($this->guestA->fresh()->is_captain)->toBeFalse()
        ->and($this->capA->fresh()->is_captain)->toBeTrue();
});

// ------------------------------------------------------------------ proof photos

it('keeps a captain\'s proof photo private to that team and admins', function () {
    Storage::fake('local');

    ($this->page)($this->captainA)
        ->set('proof1', UploadedFile::fake()->image('sheet.jpg'))
        ->assertHasNoErrors();

    $proof = TournamentBowlingProof::sole();
    expect($proof->tournament_team_id)->toBe($this->teamA->id)->and($proof->game)->toBe(1);
    Storage::disk('local')->assertExists($proof->path);

    $this->actingAs($this->captainA)->get(route('tournaments.proof', $proof))->assertOk();
    $this->actingAs($this->admin)->get(route('tournaments.proof', $proof))->assertOk();
    $this->actingAs($this->captainB)->get(route('tournaments.proof', $proof))->assertForbidden();
    $this->actingAs($this->memberA)->get(route('tournaments.proof', $proof))->assertForbidden();
});

it('refuses a proof upload from someone who is not the captain', function () {
    Storage::fake('local');

    ($this->page)($this->captainB)->set('proof1', UploadedFile::fake()->image('sheet.jpg'))->assertForbidden();

    expect(TournamentBowlingProof::count())->toBe(0);
});

it('takes only pictures as proof', function () {
    Storage::fake('local');

    ($this->page)($this->captainA)
        ->set('proof2', UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'))
        ->assertHasErrors('proof2');
});

// ------------------------------------------------------------------ setup

it('still offers roster members once a guest is in a squad', function () {
    $free = User::factory()->create(['name' => 'Free Agent']);

    Livewire::actingAs($this->admin)
        ->test(Setup::class, ['tournament' => $this->tournament])
        ->assertSee('Free Agent');
});

it('adds guests and links one to a roster member, keeping their scores', function () {
    $real = User::factory()->create(['name' => 'Puan Long']);
    app(BowlingRecorder::class)->record($this->guestA, 1, 133, $this->admin);

    $setup = Livewire::actingAs($this->admin)->test(Setup::class, ['tournament' => $this->tournament]);

    $setup->set("newGuests.{$this->teamB->id}.name", 'Visitor')
        ->set("newGuests.{$this->teamB->id}.division", 'women')
        ->call('addGuest', $this->teamB->id)
        ->assertHasNoErrors();

    expect(TournamentPlayer::where('guest_name', 'Visitor')->sole()->only('tournament_team_id', 'user_id'))
        ->toBe(['tournament_team_id' => $this->teamB->id, 'user_id' => null]);

    $setup->set("guestLinks.{$this->guestA->id}", $real->id)->call('linkGuest', $this->guestA->id)->assertHasNoErrors();

    $linked = $this->guestA->fresh();
    expect($linked->user_id)->toBe($real->id)->and($linked->guest_name)->toBeNull()
        ->and($linked->bowlingGames()->sole()->score)->toBe(133);
});

it('saves a team\'s lane', function () {
    Livewire::actingAs($this->admin)
        ->test(Setup::class, ['tournament' => $this->tournament])
        ->set("teamLanes.{$this->teamA->id}", '9 & 10')
        ->call('saveLane', $this->teamA->id);

    expect($this->teamA->fresh()->lane)->toBe('9 & 10');
});

it('creates a bowling tournament from the list page', function () {
    Livewire::actingAs($this->admin)
        ->test(Index::class)
        ->set('name', 'Strike Night')
        ->set('format', 'bowling')
        ->call('create')
        ->assertHasNoErrors();

    expect(Tournament::firstWhere('name', 'Strike Night')->isBowling())->toBeTrue();
});

// ------------------------------------------------------------------ import

it('imports the KUDETAH squads, making guests of names it cannot place', function () {
    User::factory()->create(['name' => 'Nur Shannis Binti Ali']);
    User::factory()->create(['name' => 'Aisyah One']);
    User::factory()->create(['name' => 'Aisyah Two']);

    $this->artisan('tournaments:kudetah-bowling')->assertSuccessful();

    $t = Tournament::firstWhere('slug', 'kudetah-bowling');
    expect($t->isBowling())->toBeTrue()
        ->and($t->teams()->count())->toBe(8)
        ->and($t->players()->count())->toBe(65)
        ->and($t->teams()->where('name', 'Team H')->sole()->lane)->toBe('15 & 16');

    $shannis = $t->players()->whereRelation('user', 'name', 'Nur Shannis Binti Ali')->sole();
    expect($shannis->is_captain)->toBeTrue();

    // Two roster Aisyahs and two sheet Aisyahs: neither is guessed.
    expect($t->players()->where('guest_name', 'Aisyah')->count())->toBe(2)
        ->and($t->players()->whereNull('user_id')->where('is_captain', true)->count())->toBe(0);

    // Re-running adds nobody twice.
    $this->artisan('tournaments:kudetah-bowling')->assertSuccessful();
    expect($t->players()->count())->toBe(65);
});

it('prefers an exact name over a longer one that contains it', function () {
    $mior = User::factory()->create(['name' => 'Mior']);
    User::factory()->create(['name' => 'Mior Hariz']);
    $nadiah = User::factory()->create(['name' => 'Nadiah']);
    User::factory()->create(['name' => 'Adam (Nadiah)']);

    $this->artisan('tournaments:kudetah-bowling')->assertSuccessful();

    $t = Tournament::firstWhere('slug', 'kudetah-bowling');
    expect($t->players()->where('user_id', $mior->id)->sole()->is_captain)->toBeTrue()
        ->and($t->players()->where('user_id', $nadiah->id)->sole()->is_captain)->toBeTrue();
});

it('upgrades a hand-made tournament from before bowling existed', function () {
    $shannis = User::factory()->create(['name' => 'Shannis']);
    $zaid = User::factory()->create(['name' => 'Zaid']);

    $t = Tournament::create(['name' => 'KUDETAH Bowling', 'slug' => 'kudetah-bowling']); // format defaults to group
    $a = $t->teams()->create(['name' => 'Team A', 'sort_order' => 1]);
    $b = $t->teams()->create(['name' => 'Team B', 'sort_order' => 2, 'lane' => 'Lane 99']);
    $t->players()->create(['tournament_team_id' => $a->id, 'user_id' => $shannis->id, 'division' => Division::Women]);
    $t->players()->create(['tournament_team_id' => $b->id, 'user_id' => $zaid->id, 'division' => Division::Men]);

    $this->artisan('tournaments:kudetah-bowling --dry-run')->assertSuccessful();
    expect($t->fresh()->isBowling())->toBeFalse();

    $this->artisan('tournaments:kudetah-bowling')
        ->expectsOutputToContain('in Team B on the site, Team A on the sheet')
        ->assertSuccessful();

    $t->refresh();
    expect($t->isBowling())->toBeTrue()
        ->and($a->fresh()->lane)->toBe('1 & 2')
        ->and($b->fresh()->lane)->toBe('Lane 99')                       // a lane already set is kept
        ->and($t->players()->where('user_id', $shannis->id)->sole()->is_captain)->toBeTrue()
        ->and($t->players()->where('user_id', $zaid->id)->sole()->tournament_team_id)->toBe($b->id); // not moved
});
