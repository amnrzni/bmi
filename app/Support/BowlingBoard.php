<?php

namespace App\Support;

use App\Enums\Division;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use Illuminate\Support\Collection;

/**
 * Everything the bowling page shows, worked out from one load.
 *
 * Players marked not attending are left out of progress and rankings; their
 * scores, if any were typed, are kept but not counted.
 */
class BowlingBoard
{
    /** @var array<int, array{1: ?int, 2: ?int}> player id => game => score */
    private array $scores = [];

    /** @param  Collection<int, TournamentTeam>  $teams */
    private function __construct(public readonly Collection $teams)
    {
        foreach ($teams as $team) {
            foreach ($team->players as $player) {
                $games = $player->bowlingGames->pluck('score', 'game');
                $this->scores[$player->id] = [1 => $games->get(1), 2 => $games->get(2)];
            }
        }
    }

    public static function for(Tournament $tournament): self
    {
        return new self($tournament->teams()->with(['players.user', 'players.bowlingGames'])->get());
    }

    public function team(int $id): ?TournamentTeam
    {
        return $this->teams->firstWhere('id', $id);
    }

    public function score(TournamentPlayer $player, int $game): ?int
    {
        return $this->scores[$player->id][$game] ?? null;
    }

    public function total(TournamentPlayer $player): int
    {
        return (int) array_sum(array_filter($this->scores[$player->id] ?? []));
    }

    public function hasAny(TournamentPlayer $player): bool
    {
        return $this->score($player, 1) !== null || $this->score($player, 2) !== null;
    }

    public function isDone(TournamentPlayer $player): bool
    {
        return $this->score($player, 1) !== null && $this->score($player, 2) !== null;
    }

    /** @return Collection<int, TournamentPlayer> */
    public function bowlers(?TournamentTeam $team = null): Collection
    {
        return ($team ? collect([$team]) : $this->teams)
            ->flatMap(fn (TournamentTeam $t) => $t->players)
            ->reject(fn (TournamentPlayer $p) => $p->is_out)
            ->values();
    }

    public function captain(TournamentTeam $team): ?TournamentPlayer
    {
        return $team->players->firstWhere('is_captain', true);
    }

    /**
     * @return array{team: TournamentTeam, g1: int, g2: int, total: int, bowlers: int, done: int, games: int, average: float}
     */
    public function teamLine(TournamentTeam $team): array
    {
        $bowlers = $this->bowlers($team);
        $sum = fn (int $game) => (int) $bowlers->sum(fn ($p) => $this->score($p, $game) ?? 0);
        $games = $bowlers->sum(fn ($p) => ($this->score($p, 1) !== null) + ($this->score($p, 2) !== null));
        $total = $sum(1) + $sum(2);

        return [
            'team' => $team,
            'g1' => $sum(1),
            'g2' => $sum(2),
            'total' => $total,
            'bowlers' => $bowlers->count(),
            'done' => $bowlers->filter(fn ($p) => $this->isDone($p))->count(),
            'games' => $games,
            'average' => $games ? $total / $games : 0.0,
        ];
    }

    /**
     * Teams that have bowled, best first: by total pins, or by average per game
     * for teams of different sizes. Ties fall back to the other measure, then
     * list order. Rank is shared on an exact tie.
     *
     * @return list<array{rank: int, team: TournamentTeam, g1: int, g2: int, total: int, bowlers: int, done: int, games: int, average: float}>
     */
    public function teamRanking(string $by = 'total'): array
    {
        $key = $by === 'average' ? 'average' : 'total';
        $other = $key === 'average' ? 'total' : 'average';

        $lines = $this->teams->map(fn ($team) => $this->teamLine($team))
            ->filter(fn ($line) => $line['games'] > 0)
            ->sort(fn ($a, $b) => [$b[$key], $b[$other], $a['team']->sort_order, $a['team']->id]
                <=> [$a[$key], $a[$other], $b['team']->sort_order, $b['team']->id])
            ->values();

        return $this->ranked($lines, fn ($line) => round($line[$key], 4));
    }

    /** Teams with nothing in yet, in list order, for the foot of the table. */
    public function teamsNotStarted(): Collection
    {
        return $this->teams->filter(fn ($team) => $this->teamLine($team)['games'] === 0)->values();
    }

    /**
     * One division's bowlers by total pins over both games.
     *
     * @return list<array{rank: int, player: TournamentPlayer, total: int}>
     */
    public function individuals(Division $division, int $limit = 10): array
    {
        $lines = $this->bowlers()
            ->filter(fn ($p) => $p->division === $division && $this->hasAny($p))
            ->map(fn ($p) => ['player' => $p, 'total' => $this->total($p)])
            ->sortByDesc('total')
            ->values();

        return array_slice($this->ranked($lines, fn ($line) => $line['total']), 0, $limit);
    }

    /**
     * Which game the hall is on: game 1 until every bowler has a game 1 score,
     * then game 2, then 'total' once everyone has finished.
     */
    public function currentGame(): int|string
    {
        $bowlers = $this->bowlers();

        if ($bowlers->isEmpty() || $bowlers->contains(fn ($p) => $this->score($p, 1) === null)) {
            return 1;
        }

        return $bowlers->contains(fn ($p) => $this->score($p, 2) === null) ? 2 : 'total';
    }

    /**
     * The live card: the team leading the current game and how far along it is.
     *
     * @return array{game: int|string, team: ?TournamentTeam, points: int, entered: int, bowlers: int}
     */
    public function live(): array
    {
        $game = $this->currentGame();
        $bowlers = $this->bowlers();
        $value = fn (array $line) => $game === 'total' ? $line['total'] : $line['g'.$game];

        $leader = $this->teams->map(fn ($team) => $this->teamLine($team))
            ->filter(fn ($line) => $line['games'] > 0)
            ->sort(fn ($a, $b) => [$value($b), $a['team']->sort_order] <=> [$value($a), $b['team']->sort_order])
            ->first();

        return [
            'game' => $game,
            'team' => $leader['team'] ?? null,
            'points' => $leader ? $value($leader) : 0,
            'entered' => $game === 'total'
                ? $bowlers->count()
                : $bowlers->filter(fn ($p) => $this->score($p, $game) !== null)->count(),
            'bowlers' => $bowlers->count(),
        ];
    }

    /** Standard competition ranking: 1, 2, 2, 4. */
    private function ranked(Collection $lines, callable $value): array
    {
        $out = [];
        $last = null;
        $rank = 0;

        foreach ($lines as $i => $line) {
            $v = $value($line);
            if ($v !== $last) {
                $rank = $i + 1;
                $last = $v;
            }
            $out[] = ['rank' => $rank] + $line;
        }

        return $out;
    }
}
