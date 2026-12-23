<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A photo of a lane's screen, kept as proof of what was keyed in. Private:
 * only admins and that team's captain can open it.
 */
class TournamentBowlingProof extends Model
{
    public const DISK = 'local';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['game' => 'integer'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(TournamentTeam::class, 'tournament_team_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id')->withTrashed();
    }
}
