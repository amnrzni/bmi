<?php

namespace App\Http\Controllers;

use App\Models\TournamentBowlingProof;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Opens a lane-screen photo. Only for the people who could have uploaded it:
 * admins and that team's captain. The scores themselves are public; the
 * photos can show whoever was standing at the lane.
 */
class BowlingProofController extends Controller
{
    public function __invoke(TournamentBowlingProof $proof): StreamedResponse
    {
        Gate::authorize('score-bowling-team', $proof->team);

        $disk = Storage::disk(TournamentBowlingProof::DISK);
        abort_unless($disk->exists($proof->path), 404);

        return $disk->response($proof->path);
    }
}
