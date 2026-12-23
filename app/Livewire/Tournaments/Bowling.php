<?php

namespace App\Livewire\Tournaments;

use App\Models\Tournament;
use App\Models\TournamentTeam;
use App\Services\BowlingRecorder;
use App\Support\BowlingBoard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The public page for a bowling tournament. Anyone can watch; a team's scores
 * are keyed in by that team's captain, signed in as themselves, or by an admin.
 *
 * Every write re-checks the gate for the team it touches: the component's
 * endpoint is as reachable by a guest, or by another team's captain, as by the
 * person the buttons were drawn for.
 */
#[Layout('components.layouts.app')]
class Bowling extends Component
{
    use WithFileUploads;

    public const TABS = [
        'programme' => 'Programme',
        'roster' => 'Roster',
        'matches' => 'Matches',
        'standings' => 'Standings',
    ];

    public Tournament $tournament;

    #[Url(except: 'matches')]
    public string $tab = 'matches';

    /** The team open on the Matches tab; null shows the team picker. */
    #[Url(as: 'team')]
    public ?int $teamId = null;

    #[Url(except: 'total')]
    public string $rankBy = 'total';

    /** player id => [1 => '', 2 => ''], bound to the score boxes. */
    public array $scores = [];

    /** One upload per game, for the team on screen. */
    public $proof1 = null;

    public $proof2 = null;

    public ?string $flash = null;

    public function mount(): void
    {
        abort_unless($this->tournament->isBowling(), 404);

        // The query string is typed by whoever shared the link.
        $this->tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'matches';
        $this->rankBy = $this->rankBy === 'average' ? 'average' : 'total';
        $this->teamId = $this->openTeam()?->id;

        // A captain arriving signed out comes back here after QCXIS sign-in.
        if (auth()->guest()) {
            session()->put('url.intended', $this->tournament->publicUrl());
        }

        $this->loadScores();
    }

    // ------------------------------------------------------------ navigation

    public function showTab(string $tab): void
    {
        if (array_key_exists($tab, self::TABS)) {
            $this->tab = $tab;
            $this->flash = null;
        }
    }

    public function openTeamPage(?int $teamId): void
    {
        $this->teamId = $teamId;
        $this->teamId = $this->openTeam()?->id;
        $this->flash = null;
        $this->reset('proof1', 'proof2');
        $this->resetValidation();
        $this->loadScores();
    }

    public function rankTeamsBy(string $by): void
    {
        $this->rankBy = $by === 'average' ? 'average' : 'total';
    }

    // ---------------------------------------------------------------- scores

    /** Saves as each box is left, like the paper sheet — no Save button to forget. */
    public function updatedScores(mixed $value, string $key): void
    {
        [$playerId, $game] = array_map('intval', explode('.', $key) + [1 => 0]);

        $player = $this->tournament->players()->with('team')->find($playerId);

        if (! $player) {
            return;
        }

        $this->authorizeTeam($player->team);

        $text = trim((string) $value);
        $field = "scores.{$playerId}.{$game}";

        if (in_array($game, BowlingRecorder::GAMES, true) && ! $this->isAdmin() && ! $this->tournament->bowlingGameOpen($game)) {
            // Put the box back to what is stored: nothing was saved.
            $this->scores[$playerId][$game] = (string) ($player->bowlingGames()->where('game', $game)->value('score') ?? '');
            $this->addError($field, "Game {$game} isn't open for scores yet.");

            return;
        }

        if ($text !== '' && (! ctype_digit($text) || (int) $text > BowlingRecorder::MAX_SCORE)) {
            $this->addError($field, 'A score is 0 to '.BowlingRecorder::MAX_SCORE.'.');

            return;
        }

        try {
            app(BowlingRecorder::class)->record($player, $game, $text === '' ? null : (int) $text, auth()->user());
        } catch (InvalidArgumentException $e) {
            $this->addError($field, $e->getMessage());

            return;
        }

        $this->resetValidation($field);
        $this->scores[$playerId][$game] = $text === '' ? '' : (string) (int) $text;
    }

    public function updatedProof1(): void
    {
        $this->saveProof(1);
    }

    public function updatedProof2(): void
    {
        $this->saveProof(2);
    }

    private function saveProof(int $game): void
    {
        $team = $this->openTeam() ?? abort(404);
        $this->authorizeTeam($team);

        $field = 'proof'.$game;
        $this->validate([$field => 'required|image|max:12288'], attributes: [$field => 'photo']);

        app(BowlingRecorder::class)->storeProof($team, $game, $this->{$field}, auth()->user());

        $this->reset($field);
        $this->flash = "Game {$game} photo saved for {$team->name}.";
    }

    /** Open or lock a game for captains. Admins can key in either regardless. */
    public function toggleGame(int $game): void
    {
        abort_unless($this->isAdmin(), 403);
        abort_unless(in_array($game, BowlingRecorder::GAMES, true), 404);

        $column = "bowling_game{$game}_open";
        $this->tournament->update([$column => ! $this->tournament->{$column}]);

        $this->flash = "Game {$game} is now ".($this->tournament->{$column} ? 'open' : 'locked').' for captains.';
    }

    // ---------------------------------------------------------------- squads

    /** One captain per team; tapping the captain again unsets them. Guests can't sign in, so can't captain. */
    public function toggleCaptain(int $playerId): void
    {
        abort_unless($this->isAdmin(), 403);

        $player = $this->tournament->players()->findOrFail($playerId);

        if ($player->isGuest()) {
            $this->flash = "{$player->displayName()} is a guest with no staff account, so can't sign in to key in scores.";

            return;
        }

        $becomes = ! $player->is_captain;

        DB::transaction(function () use ($player, $becomes) {
            $this->tournament->players()
                ->where('tournament_team_id', $player->tournament_team_id)
                ->update(['is_captain' => false]);

            $player->update(['is_captain' => $becomes]);
        });
    }

    public function toggleOut(int $playerId): void
    {
        abort_unless($this->isAdmin(), 403);

        $player = $this->tournament->players()->findOrFail($playerId);
        $player->update(['is_out' => ! $player->is_out]);
    }

    // -------------------------------------------------------------- helpers

    private function isAdmin(): bool
    {
        return (bool) auth()->user()?->can('manage-tournaments');
    }

    private function canScore(?TournamentTeam $team): bool
    {
        return $team !== null && (bool) auth()->user()?->can('score-bowling-team', $team);
    }

    private function authorizeTeam(TournamentTeam $team): void
    {
        abort_unless($team->tournament_id === $this->tournament->id && $this->canScore($team), 403);
    }

    private function openTeam(): ?TournamentTeam
    {
        return $this->teamId ? $this->tournament->teams()->find($this->teamId) : null;
    }

    /** Fill the boxes from what is stored, for the team on screen. */
    private function loadScores(): void
    {
        $team = $this->openTeam();

        $this->scores = $team
            ? $team->players()->with('bowlingGames')->get()->mapWithKeys(function ($player) {
                $games = $player->bowlingGames->pluck('score', 'game');

                return [$player->id => [
                    1 => $games->has(1) ? (string) $games[1] : '',
                    2 => $games->has(2) ? (string) $games[2] : '',
                ]];
            })->all()
            : [];
    }

    public function render()
    {
        $board = BowlingBoard::for($this->tournament);
        $team = $this->teamId ? $board->team($this->teamId) : null;
        $canScore = $this->canScore($team);

        return view('livewire.tournaments.bowling', [
            'board' => $board,
            'team' => $team,
            'isAdmin' => $this->isAdmin(),
            'canScore' => $canScore,
            // Someone keying in never polls, so a refresh can't land mid-score.
            'polls' => ! $this->isAdmin() && ! ($this->tab === 'matches' && $canScore),
            'proofs' => $team && $canScore ? $team->bowlingProofs()->with('uploadedBy')->get() : collect(),
            'programme' => $this->tournament->programmeRows(),
        ])->title($this->tournament->name.' — BMI Challenge');
    }
}
