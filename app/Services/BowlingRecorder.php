<?php

namespace App\Services;

use App\Models\TournamentBowlingGame;
use App\Models\TournamentBowlingProof;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;

/**
 * The only place bowling scores and proof photos are written.
 *
 * Who may write is the caller's check (the `score-bowling-team` gate); this
 * keeps the values sane and stamps every write with who made it.
 */
class BowlingRecorder
{
    /** A perfect game. */
    public const MAX_SCORE = 300;

    public const GAMES = [1, 2];

    /** A null score clears that game. */
    public function record(TournamentPlayer $player, int $game, ?int $score, User $recordedBy): ?TournamentBowlingGame
    {
        $this->assertGame($game);

        $existing = $player->bowlingGames()->where('game', $game)->first();

        if ($score === null) {
            // A model delete, so the activity log sees it.
            $existing?->delete();

            return null;
        }

        if ($score < 0 || $score > self::MAX_SCORE) {
            throw new InvalidArgumentException('A bowling score is between 0 and '.self::MAX_SCORE.'.');
        }

        $row = $existing ?? new TournamentBowlingGame(['tournament_player_id' => $player->id, 'game' => $game]);
        $row->fill(['score' => $score, 'recorded_by_user_id' => $recordedBy->id])->save();

        return $row;
    }

    public function storeProof(TournamentTeam $team, int $game, UploadedFile $photo, User $uploadedBy): TournamentBowlingProof
    {
        $this->assertGame($game);

        return $team->bowlingProofs()->create([
            'game' => $game,
            'path' => $photo->store("bowling-proofs/{$team->tournament_id}/{$team->id}", TournamentBowlingProof::DISK),
            'uploaded_by_user_id' => $uploadedBy->id,
        ]);
    }

    private function assertGame(int $game): void
    {
        if (! in_array($game, self::GAMES, true)) {
            throw new InvalidArgumentException('Bowling has games 1 and 2.');
        }
    }
}
