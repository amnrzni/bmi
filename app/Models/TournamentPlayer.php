<?php

namespace App\Models;

use App\Enums\Division;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone in a tournament squad: a roster member, or — in bowling — a guest
 * known only by name. A guest can't sign in, so can't be the one keying in.
 */
class TournamentPlayer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'division' => Division::class,
            'is_captain' => 'boolean',
            'is_out' => 'boolean',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(TournamentTeam::class, 'tournament_team_id');
    }

    /** Trashed included: someone deleted from the roster still played in this squad. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function bowlingGames(): HasMany
    {
        return $this->hasMany(TournamentBowlingGame::class);
    }

    public function isGuest(): bool
    {
        return $this->user_id === null;
    }

    public function displayName(): string
    {
        if ($this->isGuest()) {
            return $this->guest_name ?: 'Guest';
        }

        return $this->user?->displayName() ?? 'Removed member';
    }
}
